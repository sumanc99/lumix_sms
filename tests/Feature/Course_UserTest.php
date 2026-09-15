<?php

use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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

    foreach (['course_id', 'user_id'] as $column) {
        expect(Schema::hasColumn('course_user', $column))->toBeTrue("Missing column: {$column}");
    }
});

it('allows inserting a course-lecturer assignment', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCourseUserDeps();

    DB::table('course_user')->insert([
        'course_id' => $course->id,
        'user_id' => $lecturer->id,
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
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('course_user')->insert([
        'course_id' => $course->id,
        'user_id' => $lecturer->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(Illuminate\Database\QueryException::class);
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
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('course_user')->insert([
        'course_id' => $courseB->id,
        'user_id' => $lecturer->id,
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
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $lecturer->delete();

    expect(DB::table('course_user')->where('user_id', $lecturer->id)->count())->toBe(0);
});