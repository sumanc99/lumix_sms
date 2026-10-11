<?php

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use Database\Seeders\LevelSeeder;

/**
 * The Admin's one-click path: allocateAndApproveForDepartment() registers and
 * approves a department's core courses (department-owned, non-elective) at
 * each student's level, in one step, with no submit or review. Electives are
 * left out - they are still the student's own choice.
 */
function allocateAndApproveScenario(): array
{
    $school = School::factory()->create();
    LevelSeeder::seedSchool($school);
    $department = Department::factory()->create(['school_id' => $school->id]);
    $session = AcademicSession::factory()->current()->create(['school_id' => $school->id]);
    $admin = User::factory()->create(['school_id' => $school->id, 'role' => UserRole::Admin]);

    return compact('school', 'department', 'session', 'admin');
}

it('registers and approves a student for their department\'s core courses at their level, in one step', function () {
    ['school' => $school, 'department' => $department, 'session' => $session, 'admin' => $admin] = allocateAndApproveScenario();

    $core = Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level_code' => '200L']);
    $otherLevelCore = Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level_code' => '300L']);
    $elective = Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level_code' => '200L', 'is_elective' => true]);
    $facultyElective = Course::factory()->facultyElective(faculty: $department->faculty)->create(['school_id' => $school->id, 'level_code' => '200L']);
    $facultyElective->setEligibleDepartments([$department->id]);

    $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level' => '200L']);

    $result = CourseRegistrationSubmission::allocateAndApproveForDepartment($department, $session, $admin);

    expect($result)->toBe(['students' => 1, 'courses' => 1]);

    $registrations = CourseRegistration::where('student_id', $student->id)->get();

    expect($registrations)->toHaveCount(1)
        ->and($registrations->first()->course_id)->toBe($core->id)
        ->and($registrations->first()->status)->toBe('approved')
        ->and($registrations->first()->approved_by)->toBe($admin->id);

    // the other level's core course, the department's own elective and the faculty elective are untouched
    expect(CourseRegistration::whereIn('course_id', [$otherLevelCore->id, $elective->id, $facultyElective->id])->exists())->toBeFalse();

    $submission = CourseRegistrationSubmission::where('student_id', $student->id)->where('academic_session_id', $session->id)->first();

    expect($submission->status)->toBe('approved')->and($submission->reviewed_by)->toBe($admin->id);
});

it('approves a student whose list is already submitted and awaiting review, instead of skipping it', function () {
    ['school' => $school, 'department' => $department, 'session' => $session, 'admin' => $admin] = allocateAndApproveScenario();

    Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level_code' => '200L']);
    $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level' => '200L']);
    $submission = CourseRegistrationSubmission::forStudent($student, $session);
    $submission->allocateCoreCourses();
    $submission->submit();

    $result = CourseRegistrationSubmission::allocateAndApproveForDepartment($department, $session, $admin);

    expect($result)->toBe(['students' => 1, 'courses' => 1])
        ->and($submission->fresh()->status)->toBe('approved')
        ->and(CourseRegistration::where('student_id', $student->id)->where('status', 'approved')->count())->toBe(1);
});

it('picks up a core course added after the department was already approved', function () {
    ['school' => $school, 'department' => $department, 'session' => $session, 'admin' => $admin] = allocateAndApproveScenario();

    $firstCore = Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level_code' => '200L']);
    $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level' => '200L']);

    $firstResult = CourseRegistrationSubmission::allocateAndApproveForDepartment($department, $session, $admin);
    expect($firstResult)->toBe(['students' => 1, 'courses' => 1]);

    // a new core course is added to the department after the first approval
    $newCore = Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level_code' => '200L']);

    $secondResult = CourseRegistrationSubmission::allocateAndApproveForDepartment($department, $session, $admin);

    expect($secondResult)->toBe(['students' => 1, 'courses' => 1]);

    $registrations = CourseRegistration::where('student_id', $student->id)->get();

    expect($registrations)->toHaveCount(2)
        ->and($registrations->pluck('course_id')->sort()->values()->all())->toBe(collect([$firstCore->id, $newCore->id])->sort()->values()->all())
        ->and($registrations->firstWhere('course_id', $newCore->id)->status)->toBe('approved')
        ->and($registrations->firstWhere('course_id', $newCore->id)->approved_by)->toBe($admin->id);

    $submission = CourseRegistrationSubmission::where('student_id', $student->id)->where('academic_session_id', $session->id)->first();

    expect($submission->status)->toBe('approved');
});

it('skips a course already on the student\'s list instead of duplicating it', function () {
    ['school' => $school, 'department' => $department, 'session' => $session, 'admin' => $admin] = allocateAndApproveScenario();

    $course = Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level_code' => '200L']);
    $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level' => '200L']);
    CourseRegistration::factory()->create(['student_id' => $student->id, 'course_id' => $course->id, 'academic_session_id' => $session->id, 'status' => 'pending']);

    CourseRegistrationSubmission::allocateAndApproveForDepartment($department, $session, $admin);

    expect(CourseRegistration::where('student_id', $student->id)->count())->toBe(1);
});

it('attaches an elective a student is eligible for, already approved, even after their core courses were already approved', function () {
    ['school' => $school, 'department' => $department, 'session' => $session, 'admin' => $admin] = allocateAndApproveScenario();

    $core = Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level_code' => '200L']);
    $elective = Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level_code' => '200L', 'is_elective' => true]);
    $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level' => '200L']);

    // core courses already allocated & approved, same as the department button would do
    CourseRegistrationSubmission::allocateAndApproveForDepartment($department, $session, $admin);

    $submission = CourseRegistrationSubmission::forStudent($student, $session);
    $attached = $submission->addApprovedElective($elective, $admin);

    expect($attached)->toBeTrue();

    $registration = CourseRegistration::where('student_id', $student->id)->where('course_id', $elective->id)->first();

    expect($registration)->not->toBeNull()
        ->and($registration->status)->toBe('approved')
        ->and($registration->approved_by)->toBe($admin->id)
        // the core course from earlier is still there too - this only adds, never replaces
        ->and(CourseRegistration::where('student_id', $student->id)->where('course_id', $core->id)->exists())->toBeTrue();
});

it('refuses to attach a course that is not actually an elective', function () {
    ['school' => $school, 'department' => $department, 'session' => $session, 'admin' => $admin] = allocateAndApproveScenario();

    $core = Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level_code' => '200L']);
    $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level' => '200L']);

    $submission = CourseRegistrationSubmission::forStudent($student, $session);

    expect($submission->addApprovedElective($core, $admin))->toBeFalse()
        ->and(CourseRegistration::where('student_id', $student->id)->exists())->toBeFalse();
});

it('refuses to attach an elective the student is not actually eligible for', function () {
    ['school' => $school, 'department' => $department, 'session' => $session, 'admin' => $admin] = allocateAndApproveScenario();

    $otherDepartment = Department::factory()->create(['school_id' => $school->id]);
    $restrictedElective = Course::factory()->facultyElective($otherDepartment->faculty)->create(['school_id' => $school->id, 'level_code' => '200L']);
    $restrictedElective->setEligibleDepartments([$otherDepartment->id]);

    $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'level' => '200L']);

    $submission = CourseRegistrationSubmission::forStudent($student, $session);

    // only open to the other department, so it's not eligible here
    expect($submission->addApprovedElective($restrictedElective, $admin))->toBeFalse()
        ->and(CourseRegistration::where('student_id', $student->id)->exists())->toBeFalse();
});
