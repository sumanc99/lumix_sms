<?php

use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonInterface;

function setupRegistrationDeps(): array
{
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);
    $course = Course::factory()->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
    ]);
    $student = Student::factory()->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
    ]);

    return compact('school', 'faculty', 'department', 'course', 'student');
}

it('belongs to a student', function () {
    ['course' => $course, 'student' => $student] = setupRegistrationDeps();

    $registration = CourseRegistration::factory()->create([
        'student_id' => $student->id,
        'course_id' => $course->id,
    ]);

    expect($registration->student)->toBeInstanceOf(Student::class);
    expect($registration->student->id)->toBe($student->id);
});

it('belongs to a course', function () {
    ['course' => $course, 'student' => $student] = setupRegistrationDeps();

    $registration = CourseRegistration::factory()->create([
        'student_id' => $student->id,
        'course_id' => $course->id,
    ]);

    expect($registration->course)->toBeInstanceOf(Course::class);
    expect($registration->course->id)->toBe($course->id);
});

it('belongs to an approver', function () {
    ['course' => $course, 'student' => $student, 'school' => $school] = setupRegistrationDeps();
    $admin = User::factory()->staff()->create(['school_id' => $school->id]);

    $registration = CourseRegistration::factory()->create([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'status' => 'approved',
        'approved_by' => $admin->id,
        'approved_at' => now(),
    ]);

    expect($registration->approvedBy)->toBeInstanceOf(User::class);
    expect($registration->approvedBy->id)->toBe($admin->id);
});

it('has a null approver when not yet approved', function () {
    ['course' => $course, 'student' => $student] = setupRegistrationDeps();

    $registration = CourseRegistration::factory()->create([
        'student_id' => $student->id,
        'course_id' => $course->id,
    ]);

    expect($registration->approvedBy)->toBeNull();
});

it('defaults status to pending via factory', function () {
    ['course' => $course, 'student' => $student] = setupRegistrationDeps();

    $registration = CourseRegistration::factory()->create([
        'student_id' => $student->id,
        'course_id' => $course->id,
    ]);

    expect($registration->status)->toBe('pending');
});

it('casts approved_at to a datetime', function () {
    ['course' => $course, 'student' => $student] = setupRegistrationDeps();

    $registration = CourseRegistration::factory()->create([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'approved_at' => now(),
    ]);

    expect($registration->approved_at)->toBeInstanceOf(CarbonInterface::class);
});

it('can be approved by an Admin', function () {
    ['course' => $course, 'student' => $student, 'school' => $school] = setupRegistrationDeps();
    $admin = User::factory()->staff()->create(['school_id' => $school->id]);

    $registration = CourseRegistration::factory()->create([
        'student_id' => $student->id,
        'course_id' => $course->id,
    ]);

    $registration->update([
        'status' => 'approved',
        'approved_by' => $admin->id,
        'approved_at' => now(),
    ]);

    expect($registration->fresh()->status)->toBe('approved');
    expect($registration->fresh()->approved_by)->toBe($admin->id);
});
