<?php

use App\Filament\Staff\Resources\CbtTests\CbtTestResource;
use App\Models\AcademicSession;
use App\Models\CbtTest;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\User;
use App\Models\UserRole;
use Database\Seeders\LevelSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * An Admin or Exam Officer sees every course (and CBT, drafts included) of
 * their own school - no per-role scoping any more, since Lecturer/HOD are
 * gone. Only the school boundary is still enforced.
 */
function drillDownScenario(): array
{
    $school = School::factory()->create();
    $other = School::factory()->create();
    LevelSeeder::seedSchool($school);
    LevelSeeder::seedSchool($other);
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $cs = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id, 'name' => 'Computer Science']);
    $physics = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id, 'name' => 'Physics']);
    AcademicSession::factory()->current()->create(['school_id' => $school->id]);
    AcademicSession::factory()->current()->create(['school_id' => $other->id]);

    $officer = User::factory()->create(['school_id' => $school->id, 'role' => UserRole::ExamOfficer]);

    $course = fn (?Department $d, string $code, string $level = '200L', ?School $in = null) => Course::factory()->create([
        'school_id' => ($in ?? $school)->id, 'department_id' => $d?->id, 'level_code' => $level, 'code' => $code,
    ]);
    $csc = $course($cs, 'CSC201');
    $csc3 = $course($cs, 'CSC301', '300L');
    $phy = $course($physics, 'PHY201');
    $shared = $course(null, 'GST208');
    $foreign = $course(null, 'FOR201', '200L', $other);

    $cbt = fn (Course $c, string $status) => CbtTest::factory()->create([
        'course_id' => $c->id, 'academic_session_id' => AcademicSession::currentFor($c->school_id)->id, 'status' => $status, 'created_by' => $officer->id,
    ]);

    return compact('school', 'other', 'cs', 'physics', 'faculty', 'officer', 'csc', 'csc3', 'phy', 'shared', 'foreign', 'cbt');
}

it('builds a whole-school tree of every course, even those with no CBT yet', function () {
    ['cs' => $cs, 'csc' => $csc, 'csc3' => $csc3, 'officer' => $officer, 'cbt' => $cbt] = drillDownScenario();
    $cbt($csc, 'draft');

    $this->actingAs($officer);
    $tree = CbtTestResource::getDrillDown();

    expect($tree->departments()->map(fn ($r) => [$r['department']?->name, $r['courses']])->all())
        ->toBe([['Computer Science', 2], ['Physics', 1], [null, 1]])
        ->and($tree->levels($cs)->map(fn ($r) => [$r['label'], $r['courses']])->all())->toBe([['200 Level', 1], ['300 Level', 1]])
        ->and($tree->courses($cs, '200L')->map(fn ($r) => [$r['course']->code, $r['cbts']])->all())->toBe([['CSC201', 1]])
        ->and($tree->courses($cs, '300L')->pluck('course.code')->all())->toBe(['CSC301'])
        ->and($tree->courses(null, '200L')->pluck('course.code')->all())->toBe(['GST208'])
        ->and($tree->resolveCourse($csc->id)->id)->toBe($csc->id);
});

it('404s a department with no courses, and refuses a foreign school\'s ids entirely', function () {
    ['school' => $school, 'officer' => $officer, 'foreign' => $foreign, 'other' => $other] = drillDownScenario();
    $emptyFaculty = Faculty::factory()->create(['school_id' => $school->id]);
    $empty = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $emptyFaculty->id]);

    $otherFaculty = Faculty::factory()->create(['school_id' => $other->id]);
    $foreignDepartment = Department::factory()->create(['school_id' => $other->id, 'faculty_id' => $otherFaculty->id]);

    $this->actingAs($officer);
    $tree = CbtTestResource::getDrillDown();

    expect(fn () => $tree->resolveDepartment($empty->id))->toThrow(NotFoundHttpException::class)
        ->and(fn () => $tree->resolveCourse($foreign->id))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $tree->resolveDepartment($foreignDepartment->id))->toThrow(ModelNotFoundException::class);
});
