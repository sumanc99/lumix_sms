<?php

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use Database\Seeders\LevelSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function courseScopeSetup(): array
{
    $school = School::factory()->create();
    LevelSeeder::seedSchool($school);
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $otherFaculty = Faculty::factory()->create(['school_id' => $school->id]);
    $a = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id]);
    $b = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id]);
    $outside = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $otherFaculty->id]);

    return compact('school', 'faculty', 'otherFaculty', 'a', 'b', 'outside');
}

it('tells department courses, faculty electives and school-wide electives apart', function () {
    ['school' => $school, 'faculty' => $faculty, 'a' => $a] = courseScopeSetup();

    $own = Course::factory()->create(['school_id' => $school->id, 'department_id' => $a->id]);
    $shared = Course::factory()->facultyElective($faculty)->create(['school_id' => $school->id]);
    $open = Course::factory()->schoolElective()->create(['school_id' => $school->id]);

    expect($own->scope)->toBe('department')->and($own->faculty_id)->toBe($faculty->id)->and($own->is_elective)->toBeFalse()
        ->and($shared->scope)->toBe('faculty')->and($shared->department_id)->toBeNull()->and($shared->is_elective)->toBeTrue()
        ->and($open->scope)->toBe('school')->and($open->faculty_id)->toBeNull()->and($open->is_elective)->toBeTrue()
        ->and(Course::departmentCourses()->pluck('id')->all())->toBe([$own->id])
        ->and(Course::facultyElectives()->pluck('id')->all())->toBe([$shared->id])
        ->and(Course::schoolElectives()->pluck('id')->all())->toBe([$open->id]);
});

it('keeps a shared elective as one course linked to the departments allowed to take it', function () {
    ['school' => $school, 'faculty' => $faculty, 'a' => $a, 'b' => $b, 'outside' => $outside] = courseScopeSetup();
    $shared = Course::factory()->facultyElective($faculty)->create(['school_id' => $school->id]);

    $shared->setEligibleDepartments([$a->id, $b->id]);

    expect(Course::count())->toBe(1)
        ->and($shared->eligibleDepartments()->pluck('departments.id')->all())->toEqualCanonicalizing([$a->id, $b->id])
        ->and(fn () => $shared->setEligibleDepartments([$outside->id]))->toThrow(DomainException::class)  // other faculty
        ->and(fn () => $shared->setEligibleDepartments([Department::factory()->create()->id]))->toThrow(DomainException::class); // other school
});

it('lets only eligible departments take a shared elective; school-wide ones default to everyone', function () {
    ['school' => $school, 'faculty' => $faculty, 'a' => $a, 'b' => $b, 'outside' => $outside] = courseScopeSetup();
    $shared = Course::factory()->facultyElective($faculty)->create(['school_id' => $school->id]);
    $shared->setEligibleDepartments([$a->id]);
    $open = Course::factory()->schoolElective()->create(['school_id' => $school->id]);
    $restricted = Course::factory()->schoolElective()->create(['school_id' => $school->id]);
    $restricted->setEligibleDepartments([$b->id]);

    $ids = fn (Department $d) => Course::availableToDepartment($d->id)->pluck('id')->all();

    expect($ids($a))->toEqualCanonicalizing([$shared->id, $open->id])
        ->and($ids($b))->toEqualCanonicalizing([$open->id, $restricted->id])
        ->and($ids($outside))->toEqualCanonicalizing([$open->id]);
});

it('offers students the electives open to their department when registering', function () {
    ['school' => $school, 'faculty' => $faculty, 'a' => $a, 'b' => $b] = courseScopeSetup();
    $session = AcademicSession::factory()->current()->create(['school_id' => $school->id]);

    $shared = Course::factory()->facultyElective($faculty)->create(['school_id' => $school->id, 'level_code' => '200L']);
    $shared->setEligibleDepartments([$a->id]);
    $open = Course::factory()->schoolElective()->create(['school_id' => $school->id, 'level_code' => '200L']);

    $studentA = Student::factory()->create(['school_id' => $school->id, 'department_id' => $a->id, 'level' => '200L']);
    $studentB = Student::factory()->create(['school_id' => $school->id, 'department_id' => $b->id, 'level' => '200L']);

    $forA = CourseRegistrationSubmission::forStudent($studentA, $session)->eligibleCourses()->pluck('id')->all();
    $forB = CourseRegistrationSubmission::forStudent($studentB, $session)->eligibleCourses()->pluck('id')->all();

    expect($forA)->toEqualCanonicalizing([$shared->id, $open->id])
        ->and($forB)->toBe([$open->id])
        ->and(fn () => CourseRegistrationSubmission::forStudent($studentB, $session)->addCourse($shared))->toThrow(DomainException::class);
});

it('never lets a course reach another school, even bypassing the model', function () {
    ['school' => $school, 'faculty' => $faculty, 'a' => $a] = courseScopeSetup();
    $foreignDepartment = Department::factory()->create();
    $shared = Course::factory()->facultyElective($faculty)->create(['school_id' => $school->id]);

    expect(fn () => DB::table('course_department')->insert([
        'course_id' => $shared->id, 'department_id' => $foreignDepartment->id, 'school_id' => $school->id,
        'created_at' => now(), 'updated_at' => now(),
    ]))->toThrow(QueryException::class)
        ->and(fn () => Course::factory()->create([
            'school_id' => $school->id,
            'department_id' => $foreignDepartment->id,
        ]))->toThrow(QueryException::class)
        ->and(fn () => Course::factory()->facultyElective(Faculty::factory()->create())->create(['school_id' => $school->id]))
        ->toThrow(QueryException::class);
});

it('lets the Admin or Exam Officer view every course of their school, regardless of a shared elective\'s eligibility list', function () {
    ['school' => $school, 'faculty' => $faculty, 'a' => $a, 'b' => $b] = courseScopeSetup();
    $officer = User::factory()->create(['school_id' => $school->id, 'role' => UserRole::ExamOfficer]);
    $foreignOfficer = User::factory()->create(['school_id' => School::factory()->create()->id, 'role' => UserRole::ExamOfficer]);

    $forA = Course::factory()->facultyElective($faculty)->create(['school_id' => $school->id]);
    $forA->setEligibleDepartments([$a->id]);
    $forB = Course::factory()->facultyElective($faculty)->create(['school_id' => $school->id]);
    $forB->setEligibleDepartments([$b->id]);
    $open = Course::factory()->schoolElective()->create(['school_id' => $school->id]);

    expect($officer->can('view', $forA))->toBeTrue()
        ->and($officer->can('view', $forB))->toBeTrue()
        ->and($officer->can('view', $open))->toBeTrue()
        ->and($foreignOfficer->can('view', $forA))->toBeFalse();
});
