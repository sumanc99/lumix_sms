<?php

use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function setupCbtTestDeps(): array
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

it('creates the cbt_tests table with expected columns', function () {
    expect(Schema::hasTable('cbt_tests'))->toBeTrue();

    foreach (['course_id', 'created_by', 'title', 'duration_minutes', 'starts_at', 'ends_at', 'status'] as $column) {
        expect(Schema::hasColumn('cbt_tests', $column))->toBeTrue("Missing column: {$column}");
    }
});

it('defaults status to draft', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestDeps();

    DB::table('cbt_tests')->insert([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
        'title' => 'Midterm CBT',
        'duration_minutes' => 60,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('cbt_tests')->where('title', 'Midterm CBT')->first();

    expect($row->status)->toBe('draft');
});

it('only allows draft, live, or closed as status', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestDeps();

    expect(fn () => DB::table('cbt_tests')->insert([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
        'title' => 'Invalid Status Test',
        'duration_minutes' => 60,
        'status' => 'archived',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(Illuminate\Database\QueryException::class);
});

it('allows starts_at and ends_at to be nullable', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestDeps();

    DB::table('cbt_tests')->insert([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
        'title' => 'No Schedule Test',
        'duration_minutes' => 45,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('cbt_tests')->where('title', 'No Schedule Test')->first();

    expect($row->starts_at)->toBeNull();
    expect($row->ends_at)->toBeNull();
});

it('stores duration_minutes, starts_at, and ends_at correctly', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestDeps();
    $start = now();
    $end = now()->addHour();

    DB::table('cbt_tests')->insert([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
        'title' => 'Scheduled Test',
        'duration_minutes' => 90,
        'starts_at' => $start,
        'ends_at' => $end,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('cbt_tests')->where('title', 'Scheduled Test')->first();

    expect((int) $row->duration_minutes)->toBe(90);
    expect($row->starts_at)->not->toBeNull();
    expect($row->ends_at)->not->toBeNull();
});

it('deletes the cbt test when the course is deleted', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestDeps();

    DB::table('cbt_tests')->insert([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
        'title' => 'Cascade Course Test',
        'duration_minutes' => 60,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $course->delete();

    expect(DB::table('cbt_tests')->where('course_id', $course->id)->count())->toBe(0);
});

it('deletes the cbt test when the creating lecturer is deleted', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestDeps();

    DB::table('cbt_tests')->insert([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
        'title' => 'Cascade Lecturer Test',
        'duration_minutes' => 60,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $lecturer->delete();

    expect(DB::table('cbt_tests')->where('created_by', $lecturer->id)->count())->toBe(0);
});