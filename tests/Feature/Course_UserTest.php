<?php

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function courseUserSession(Course $course, string $name = '2025/2026 - First Semester'): AcademicSession
{
    return AcademicSession::firstOrCreate(['school_id' => $course->school_id, 'name' => $name]);
}

function setupCourseUserDeps(): array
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
    $lecturer = User::factory()->staff()->create(['school_id' => $school->id]);

    return compact('school', 'faculty', 'department', 'course', 'lecturer');
}

it('creates the course_user table with expected columns', function () {
    expect(Schema::hasTable('course_user'))->toBeTrue();

    foreach (['course_id', 'user_id', 'academic_session_id'] as $column) {
        expect(Schema::hasColumn('course_user', $column))->toBeTrue("Missing column: {$column}");
    }
});

it('allows inserting a course-lecturer assignment', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCourseUserDeps();

    DB::table('course_user')->insert([
        'course_id' => $course->id,
        'user_id' => $lecturer->id,
        'academic_session_id' => courseUserSession($course)->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(DB::table('course_user')
        ->where('course_id', $course->id)
        ->where('user_id', $lecturer->id)
        ->exists())->toBeTrue();
});

it('prevents assigning the same lecturer to the same course twice', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCourseUserDeps();

    DB::table('course_user')->insert([
        'course_id' => $course->id,
        'user_id' => $lecturer->id,
        'academic_session_id' => courseUserSession($course)->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('course_user')->insert([
        'course_id' => $course->id,
        'user_id' => $lecturer->id,
        'academic_session_id' => courseUserSession($course)->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('allows the same lecturer to be assigned to different courses', function () {
    ['course' => $courseA, 'lecturer' => $lecturer, 'school' => $school, 'department' => $department] = setupCourseUserDeps();
    $courseB = Course::factory()->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
    ]);

    DB::table('course_user')->insert([
        'course_id' => $courseA->id,
        'user_id' => $lecturer->id,
        'academic_session_id' => courseUserSession($courseA)->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('course_user')->insert([
        'course_id' => $courseB->id,
        'user_id' => $lecturer->id,
        'academic_session_id' => courseUserSession($courseB)->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(DB::table('course_user')->where('user_id', $lecturer->id)->count())->toBe(2);
});

it('removes the assignment when the course is deleted', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCourseUserDeps();

    DB::table('course_user')->insert([
        'course_id' => $course->id,
        'user_id' => $lecturer->id,
        'academic_session_id' => courseUserSession($course)->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $course->delete();

    expect(DB::table('course_user')->where('course_id', $course->id)->count())->toBe(0);
});

it('removes the assignment when the lecturer is deleted', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCourseUserDeps();

    DB::table('course_user')->insert([
        'course_id' => $course->id,
        'user_id' => $lecturer->id,
        'academic_session_id' => courseUserSession($course)->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $lecturer->delete();

    expect(DB::table('course_user')->where('user_id', $lecturer->id)->count())->toBe(0);
});
it('allows the same lecturer on the same course in different sessions', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCourseUserDeps();

    foreach (['2025/2026 - First Semester', '2025/2026 - Second Semester'] as $name) {
        DB::table('course_user')->insert([
            'course_id' => $course->id,
            'user_id' => $lecturer->id,
            'academic_session_id' => courseUserSession($course, $name)->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    expect(DB::table('course_user')->where('course_id', $course->id)->count())->toBe(2);
});

it('lists only the current session\'s lecturers on a course, and keeps past sessions', function () {
    ['course' => $course, 'lecturer' => $lecturer, 'school' => $school] = setupCourseUserDeps();
    $other = User::factory()->staff()->create(['school_id' => $school->id]);
    $past = AcademicSession::factory()->create(['school_id' => $school->id, 'is_current' => false]);
    $current = AcademicSession::factory()->current()->create(['school_id' => $school->id]);

    $course->lecturersForSession($past)->sync([$other->id]);
    $course->lecturersForSession($current)->sync([$lecturer->id]);

    expect($course->lecturers()->pluck('users.id')->all())->toBe([$lecturer->id])
        ->and($lecturer->coursesTaught()->pluck('courses.id')->all())->toBe([$course->id])
        ->and($other->coursesTaught()->count())->toBe(0)
        ->and($course->lecturersForSession($past)->pluck('users.id')->all())->toBe([$other->id]);
});

it('assigns only lecturers of the course\'s own school and needs a current session', function () {
    ['course' => $course, 'lecturer' => $lecturer, 'school' => $school] = setupCourseUserDeps();
    $foreign = User::factory()->staff()->create(['school_id' => School::factory()->create()->id]);

    expect(fn () => $course->assignLecturers([$lecturer->id]))->toThrow(DomainException::class);

    AcademicSession::factory()->current()->create(['school_id' => $school->id]);
    $lecturerRole = Role::firstOrCreate(['name' => 'Lecturer']);
    $lecturer->roles()->attach($lecturerRole);
    $foreign->roles()->attach($lecturerRole);

    $course->assignLecturers([$lecturer->id, $foreign->id]);

    expect($course->lecturers()->pluck('users.id')->all())->toBe([$lecturer->id]);
});

it('copies lecturer assignments to a new session of the same school only', function () {
    ['course' => $course, 'lecturer' => $lecturer, 'school' => $school] = setupCourseUserDeps();
    $old = AcademicSession::factory()->create(['school_id' => $school->id]);
    $new = AcademicSession::factory()->create(['school_id' => $school->id]);
    $foreign = AcademicSession::factory()->create();
    $course->lecturersForSession($old)->sync([$lecturer->id]);

    expect($new->copyLecturersFrom($old))->toBe(1)
        ->and($new->copyLecturersFrom($old))->toBe(0)
        ->and($course->lecturersForSession($new)->pluck('users.id')->all())->toBe([$lecturer->id])
        ->and(fn () => $new->copyLecturersFrom($foreign))->toThrow(DomainException::class);
});
