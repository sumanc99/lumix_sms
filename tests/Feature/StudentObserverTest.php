<?php

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\School;
use App\Models\Student;
use App\Models\StudentLevelHistory;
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

it('records the first level and every change, with who made it and the academic year', function () {
    ['department' => $department, 'session' => $session, 'admin' => $admin] = studentObserverScenario();
    $session->update(['academic_year' => '2025/2026']);

    test()->actingAs($admin);
    $student = Student::factory()->create(['school_id' => $department->school_id, 'department_id' => $department->id, 'level' => '100L']);

    $student->levelChangeReason = 'Moved up after review';
    $student->update(['level' => '200L']);
    $student->update(['name' => 'Renamed']); // not a level change

    $rows = StudentLevelHistory::query()->where('student_id', $student->id)->orderBy('id')->get();

    expect($rows)->toHaveCount(2)
        ->and($rows[0]->only(['from_level_code', 'to_level_code', 'reason']))->toBe(['from_level_code' => null, 'to_level_code' => '100L', 'reason' => null])
        ->and($rows[1]->only(['from_level_code', 'to_level_code', 'reason', 'academic_year', 'changed_by', 'user_id', 'school_id']))->toBe([
            'from_level_code' => '100L',
            'to_level_code' => '200L',
            'reason' => 'Moved up after review',
            'academic_year' => '2025/2026',
            'changed_by' => $admin->name,
            'user_id' => $admin->id,
            'school_id' => $student->school_id,
        ])
        ->and($student->levelChangeReason)->toBeNull();
});

it('records level changes made without a signed-in user as System', function () {
    ['department' => $department] = studentObserverScenario();

    $student = Student::factory()->create(['school_id' => $department->school_id, 'department_id' => $department->id, 'level' => '100L']);

    expect($student->levelHistories()->sole()->only(['changed_by', 'user_id']))->toBe(['changed_by' => 'System', 'user_id' => null]);
});

it('records nothing for a student created without a level', function () {
    ['department' => $department] = studentObserverScenario();

    $student = Student::factory()->create(['school_id' => $department->school_id, 'department_id' => $department->id]);

    expect($student->levelHistories()->count())->toBe(0);
});

it('allocates nothing automatically to graduated or withdrawn students', function (string $status) {
    ['department' => $department, 'session' => $session, 'admin' => $admin] = studentObserverScenario();

    test()->actingAs($admin);
    $student = Student::factory()->create([
        'school_id' => $department->school_id,
        'department_id' => $department->id,
        'level' => '200L',
        'academic_status' => $status,
    ]);
    $submission = CourseRegistrationSubmission::forStudent($student, $session);

    expect($submission->registrations()->count())->toBe(0)
        ->and(CourseRegistrationSubmission::allocateForDepartment($department, $session))->toBe(['students' => 0, 'courses' => 0])
        ->and(CourseRegistrationSubmission::allocateAndApproveForDepartment($department, $session, $admin))->toBe(['students' => 0, 'courses' => 0])
        ->and($submission->allocateCoreCourses())->toBe(0)
        ->and(Course::query()->where('department_id', $department->id)->count())->toBeGreaterThan(0);
})->with([Student::GRADUATED, Student::WITHDRAWN]);

it('makes new students active by default', function () {
    ['department' => $department] = studentObserverScenario();

    $student = Student::factory()->create(['school_id' => $department->school_id, 'department_id' => $department->id]);

    expect($student->academic_status)->toBe(Student::ACTIVE)
        ->and($student->fresh()->isActive())->toBeTrue();
});

it('accepts only two consecutive years as an academic year', function (string $value, bool $valid) {
    expect(Student::isAcademicYear($value))->toBe($valid);
})->with([
    ['2023/2024', true],
    ['2023/2025', false],
    ['2023-2024', false],
    ['23/24', false],
]);
