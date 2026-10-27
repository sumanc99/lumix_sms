<?php

use App\Models\AcademicSession;
use App\Models\Assessment;
use App\Models\AssessmentResult;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use App\Policies\CoursePolicy;

/**
 * A student with an approved registration for an elective in the same school.
 *
 * @return array{school: School, course: Course, session: AcademicSession, registration: CourseRegistration}
 */
function electiveRegistration(): array
{
    $school = School::factory()->create();
    $department = Department::factory()->create(['school_id' => $school->id]);
    $session = AcademicSession::factory()->create(['school_id' => $school->id]);
    $course = Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'is_elective' => true]);
    $student = Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id]);

    $registration = CourseRegistration::factory()->approved()->create([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'academic_session_id' => $session->id,
    ]);

    return ['school' => $school, 'course' => $course, 'session' => $session, 'registration' => $registration];
}

function recordMarkFor(CourseRegistration $registration): AssessmentResult
{
    $assessment = Assessment::factory()->create([
        'course_id' => $registration->course_id,
        'academic_session_id' => $registration->academic_session_id,
    ]);

    return AssessmentResult::factory()->create([
        'assessment_id' => $assessment->id,
        'course_registration_id' => $registration->id,
    ]);
}

it('lets the school admin delete a course nobody has registered for', function () {
    $course = Course::factory()->create();
    $admin = User::factory()->create(['school_id' => $course->school_id, 'role' => UserRole::Admin]);

    expect($admin->can('delete', $course))->toBeTrue();
});

it('refuses to delete a course that has registrations, and says why', function () {
    ['school' => $school, 'course' => $course] = electiveRegistration();
    $admin = User::factory()->create(['school_id' => $school->id, 'role' => UserRole::Admin]);

    $response = (new CoursePolicy)->delete($admin, $course);

    expect($response->denied())->toBeTrue()
        ->and($response->message())->toBe(CoursePolicy::HAS_REGISTRATIONS_MESSAGE);
});

it('still refuses other schools and exam officers without a reason, so the button stays hidden for them', function () {
    $course = Course::factory()->create();
    $foreignAdmin = User::factory()->create(['school_id' => School::factory()->create()->id, 'role' => UserRole::Admin]);
    $officer = User::factory()->create(['school_id' => $course->school_id, 'role' => UserRole::ExamOfficer]);

    foreach ([$foreignAdmin, $officer] as $user) {
        $response = (new CoursePolicy)->delete($user, $course);

        expect($response->denied())->toBeTrue()
            ->and($response->message())->toBeNull();
    }
});

it('refuses to delete a registration that has marks, keeping both', function () {
    ['registration' => $registration] = electiveRegistration();
    $mark = recordMarkFor($registration);

    expect(fn () => $registration->delete())->toThrow(DomainException::class, CourseRegistration::HAS_MARKS_MESSAGE);

    expect(CourseRegistration::query()->whereKey($registration->id)->exists())->toBeTrue()
        ->and(AssessmentResult::query()->whereKey($mark->id)->exists())->toBeTrue();
});

it('treats an absence as a recorded mark', function () {
    ['registration' => $registration] = electiveRegistration();
    recordMarkFor($registration)->update(['score' => null, 'status' => AssessmentResult::ABSENT]);

    expect($registration->hasRecordedMarks())->toBeTrue()
        ->and(fn () => $registration->delete())->toThrow(DomainException::class);
});

it('still deletes a registration without marks', function () {
    ['registration' => $registration] = electiveRegistration();

    $registration->delete();

    expect(CourseRegistration::query()->whereKey($registration->id)->exists())->toBeFalse();
});

it('will not remove an approved elective once it has marks', function () {
    ['registration' => $registration, 'session' => $session] = electiveRegistration();
    recordMarkFor($registration);
    $submission = CourseRegistrationSubmission::forStudent($registration->student, $session);

    expect($submission->removeApprovedElective($registration))->toBeFalse()
        ->and(CourseRegistration::query()->whereKey($registration->id)->exists())->toBeTrue();
});

it('still removes an approved elective without marks', function () {
    ['registration' => $registration, 'session' => $session] = electiveRegistration();
    $submission = CourseRegistrationSubmission::forStudent($registration->student, $session);

    expect($submission->removeApprovedElective($registration))->toBeTrue()
        ->and(CourseRegistration::query()->whereKey($registration->id)->exists())->toBeFalse();
});
