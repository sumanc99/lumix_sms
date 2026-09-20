<?php

use App\Filament\Staff\Resources\CbtTests\CbtDrillDown;
use App\Filament\Staff\Resources\CbtTests\CbtTestResource;
use App\Models\AcademicSession;
use App\Models\CbtTest;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Database\Seeders\LevelSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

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

    $user = fn (string $role, School $in) => tap(User::factory()->create(['school_id' => $in->id]), fn (User $u) => $u->roles()->attach(Role::firstOrCreate(['name' => $role])));
    $lecturer = $user('Lecturer', $school);
    $officer = $user('Exam Officer', $school);

    $course = fn (?Department $d, string $code, string $level = '200L', ?School $in = null) => Course::factory()->create([
        'school_id' => ($in ?? $school)->id, 'department_id' => $d?->id, 'level_code' => $level, 'code' => $code,
    ]);
    $csc = $course($cs, 'CSC201');
    $csc3 = $course($cs, 'CSC301', '300L');
    $phy = $course($physics, 'PHY201');
    $shared = $course(null, 'GST208');
    $foreign = $course(null, 'FOR201', '200L', $other);

    $csc->assignLecturers([$lecturer->id]);
    $csc3->assignLecturers([$lecturer->id]);
    $shared->assignLecturers([$lecturer->id]);

    $cbt = fn (Course $c, string $status) => CbtTest::factory()->create([
        'course_id' => $c->id, 'academic_session_id' => AcademicSession::currentFor($c->school_id)->id, 'status' => $status, 'created_by' => $lecturer->id,
    ]);

    return compact('school', 'cs', 'physics', 'lecturer', 'officer', 'csc', 'csc3', 'phy', 'shared', 'foreign', 'cbt');
}

it('builds a lecturer\'s tree from the courses they teach, even those with no CBT yet', function () {
    ['lecturer' => $lecturer, 'cs' => $cs, 'csc' => $csc, 'csc3' => $csc3, 'shared' => $shared, 'cbt' => $cbt] = drillDownScenario();
    $cbt($csc, 'pending_review');
    $this->actingAs($lecturer);
    $tree = CbtTestResource::getDrillDown();

    expect($tree->departments()->map(fn ($r) => [$r['department']?->name, $r['courses'], $r['pending']])->all())
        ->toBe([['Computer Science', 2, 1], [null, 1, 0]])                       // no Physics; shared electives on their own
        ->and($tree->levels($cs)->map(fn ($r) => [$r['label'], $r['courses']])->all())->toBe([['200 Level', 1], ['300 Level', 1]])
        ->and($tree->courses($cs, '200L')->map(fn ($r) => [$r['course']->code, $r['cbts'], $r['pending']])->all())->toBe([['CSC201', 1, 1]])
        ->and($tree->courses($cs, '300L')->pluck('course.code')->all())->toBe(['CSC301'])
        ->and($tree->courses(null, '200L')->pluck('course.code')->all())->toBe(['GST208'])
        ->and($tree->resolveCourse($csc->id)->id)->toBe($csc->id);
});

it('builds an exam officer\'s tree only from submitted CBTs of their school', function () {
    ['officer' => $officer, 'cbt' => $cbt, 'csc' => $csc, 'phy' => $phy, 'foreign' => $foreign, 'cs' => $cs, 'physics' => $physics] = drillDownScenario();
    $cbt($csc, 'draft');                      // a draft is not the officer's
    $cbt($phy, 'live');
    $cbt($foreign, 'pending_review');         // another school

    $this->actingAs($officer);
    $tree = CbtTestResource::getDrillDown();

    expect($tree->departments()->pluck('department.name')->all())->toBe(['Physics'])
        ->and($tree->courses($physics, '200L')->pluck('course.code')->all())->toBe(['PHY201']);

    expect(fn () => $tree->resolveCourse($csc->id))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $tree->resolveCourse($foreign->id))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $tree->resolveDepartment($cs->id))->toThrow(NotFoundHttpException::class);
});

it('refuses departments and courses the user cannot reach', function () {
    ['lecturer' => $lecturer, 'physics' => $physics, 'phy' => $phy, 'foreign' => $foreign] = drillDownScenario();
    $this->actingAs($lecturer);
    $tree = CbtTestResource::getDrillDown();

    expect(fn () => $tree->resolveDepartment($physics->id))->toThrow(NotFoundHttpException::class)
        ->and(fn () => $tree->resolveCourse($phy->id))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $tree->resolveCourse($foreign->id))->toThrow(ModelNotFoundException::class)
        ->and($tree->resolveDepartment(CbtDrillDown::SHARED))->toBeNull();
});
