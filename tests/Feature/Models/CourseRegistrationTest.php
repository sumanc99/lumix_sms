<?php

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function setupCourseRegistrationDeps(): array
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
    $academicSession = AcademicSession::factory()->create(['school_id' => $school->id]);

    return compact('school', 'faculty', 'department', 'course', 'student', 'academicSession');
}

it('creates the course_registrations table with expected columns', function () {
    expect(Schema::hasTable('course_registrations'))->toBeTrue();

    foreach (['student_id', 'course_id', 'academic_session_id', 'status', 'approved_by', 'approved_at'] as $column) {
        expect(Schema::hasColumn('course_registrations', $column))->toBeTrue("Missing column: {$column}");
    }
});

it('defaults status to pending', function () {
    ['course' => $course, 'student' => $student, 'academicSession' => $academicSession] = setupCourseRegistrationDeps();

    DB::table('course_registrations')->insert([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'academic_session_id' => $academicSession->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('course_registrations')
        ->where('student_id', $student->id)
        ->where('course_id', $course->id)
        ->first();

    expect($row->status)->toBe('pending');
});

it('only allows pending, approved, or rejected as status', function () {
    ['course' => $course, 'student' => $student, 'academicSession' => $academicSession] = setupCourseRegistrationDeps();

    expect(fn () => DB::table('course_registrations')->insert([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'academic_session_id' => $academicSession->id,
        'status' => 'maybe',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('prevents duplicate registration for the same student, course, and session', function () {
    ['course' => $course, 'student' => $student, 'academicSession' => $academicSession] = setupCourseRegistrationDeps();

    DB::table('course_registrations')->insert([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'academic_session_id' => $academicSession->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('course_registrations')->insert([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'academic_session_id' => $academicSession->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('allows the same student and course to register across different sessions', function () {
    ['course' => $course, 'student' => $student, 'school' => $school, 'academicSession' => $sessionA] = setupCourseRegistrationDeps();
    $sessionB = AcademicSession::factory()->create(['school_id' => $school->id]);

    DB::table('course_registrations')->insert([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'academic_session_id' => $sessionA->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('course_registrations')->insert([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'academic_session_id' => $sessionB->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(DB::table('course_registrations')
        ->where('student_id', $student->id)
        ->where('course_id', $course->id)
        ->count())->toBe(2);
});

it('records who approved a registration and when', function () {
    ['course' => $course, 'student' => $student, 'school' => $school, 'academicSession' => $academicSession] = setupCourseRegistrationDeps();
    $hod = User::factory()->staff()->create(['school_id' => $school->id]);

    $id = DB::table('course_registrations')->insertGetId([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'academic_session_id' => $academicSession->id,
        'status' => 'approved',
        'approved_by' => $hod->id,
        'approved_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('course_registrations')->where('id', $id)->first();

    expect($row->status)->toBe('approved');
    expect($row->approved_by)->toBe($hod->id);
    expect($row->approved_at)->not->toBeNull();
});

it('sets approved_by to null when the approving user is deleted, without deleting the registration', function () {
    ['course' => $course, 'student' => $student, 'school' => $school, 'academicSession' => $academicSession] = setupCourseRegistrationDeps();
    $hod = User::factory()->staff()->create(['school_id' => $school->id]);

    $id = DB::table('course_registrations')->insertGetId([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'academic_session_id' => $academicSession->id,
        'status' => 'approved',
        'approved_by' => $hod->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $hod->delete();

    $row = DB::table('course_registrations')->where('id', $id)->first();

    expect($row)->not->toBeNull();
    expect($row->approved_by)->toBeNull();
});

it('deletes the registration when the student is deleted', function () {
    ['course' => $course, 'student' => $student, 'academicSession' => $academicSession] = setupCourseRegistrationDeps();

    DB::table('course_registrations')->insert([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'academic_session_id' => $academicSession->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $student->delete();

    expect(DB::table('course_registrations')->where('student_id', $student->id)->count())->toBe(0);
});

it('deletes the registration when the course is deleted', function () {
    ['course' => $course, 'student' => $student, 'academicSession' => $academicSession] = setupCourseRegistrationDeps();

    DB::table('course_registrations')->insert([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'academic_session_id' => $academicSession->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $course->delete();

    expect(DB::table('course_registrations')->where('course_id', $course->id)->count())->toBe(0);
});

it('deletes the registration when the academic session is deleted', function () {
    ['course' => $course, 'student' => $student, 'academicSession' => $academicSession] = setupCourseRegistrationDeps();

    DB::table('course_registrations')->insert([
        'student_id' => $student->id,
        'course_id' => $course->id,
        'academic_session_id' => $academicSession->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $academicSession->delete();

    expect(DB::table('course_registrations')->where('academic_session_id', $academicSession->id)->count())->toBe(0);
});
