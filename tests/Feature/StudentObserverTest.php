<?php

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use Database\Seeders\LevelSeeder;

function studentObserverScenario(): array
{
    $school = School::factory()->create();
    LevelSeeder::seedSchool($school);

    $department = Department::factory()->create(['school_id' => $school->id, 'programme_type' => 'degree']);
    $session = AcademicSession::factory()->current()->create(['school_id' => $school->id, 'semester' => 'first']);
    $admin = User::factory()->create(['school_id' => $school->id, 'role' => UserRole::Admin]);

    Course::factory()->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
        'level_code' => '200L',
        'semester' => 'first',
        'is_elective' => false,
    ]);

    $elective = Course::factory()->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
        'level_code' => '200L',
        'semester' => 'first',
        'is_elective' => true,
    ]);

    return compact('school', 'department', 'session', 'admin', 'elective');
}

it('allocates a new student\'s core courses into their draft without approving the list', function () {
    ['department' => $department, 'session' => $session, 'admin' => $admin] = studentObserverScenario();

    test()->actingAs($admin);
    $student = Student::factory()->create([
        'school_id' => $department->school_id,
        'department_id' => $department->id,
        'level' => '200L',
    ]);

    $submission = CourseRegistrationSubmission::forStudent($student, $session);

    expect($submission->status)->toBe(CourseRegistrationSubmission::DRAFT)
        ->and($submission->isEditable())->toBeTrue()
        ->and($submission->registrations()->count())->toBe(1);
});

it('lets the student still add an elective and submit the list after core courses were auto-allocated', function () {
    ['department' => $department, 'session' => $session, 'admin' => $admin, 'elective' => $elective] = studentObserverScenario();

    test()->actingAs($admin);
    $student = Student::factory()->create([
        'school_id' => $department->school_id,
        'department_id' => $department->id,
        'level' => '200L',
    ]);

    $submission = CourseRegistrationSubmission::forStudent($student, $session);
    $submission->addCourse($elective);
    $submission->submit();

    expect($submission->status)->toBe(CourseRegistrationSubmission::SUBMITTED)
        ->and($submission->registrations()->count())->toBe(2);
});

it('does nothing when no admin or exam officer is signed in, e.g. a factory creating a student directly', function () {
    ['department' => $department, 'session' => $session] = studentObserverScenario();

    $student = Student::factory()->create([
        'school_id' => $department->school_id,
        'department_id' => $department->id,
        'level' => '200L',
    ]);

    $submission = CourseRegistrationSubmission::forStudent($student, $session);

    expect($submission->registrations()->count())->toBe(0);
});
