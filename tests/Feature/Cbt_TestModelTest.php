<?php

use App\Models\CbtTest;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\User;

function setupCbtTestModelDeps(): array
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

it('belongs to a course', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestModelDeps();

    $test = CbtTest::factory()->create([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
    ]);

    expect($test->course)->toBeInstanceOf(Course::class);
    expect($test->course->id)->toBe($course->id);
});

it('belongs to a creator', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestModelDeps();

    $test = CbtTest::factory()->create([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
    ]);

    expect($test->createdBy)->toBeInstanceOf(User::class);
    expect($test->createdBy->id)->toBe($lecturer->id);
});

it('defaults status to draft via factory', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestModelDeps();

    $test = CbtTest::factory()->create([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
    ]);

    expect($test->status)->toBe('draft');
});

it('can be created in a live state', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestModelDeps();

    $test = CbtTest::factory()->live()->create([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
    ]);

    expect($test->status)->toBe('live');
    expect($test->starts_at)->not->toBeNull();
    expect($test->ends_at)->not->toBeNull();
});

it('casts starts_at and ends_at to datetime', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestModelDeps();

    $test = CbtTest::factory()->create([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
        'starts_at' => now(),
        'ends_at' => now()->addHour(),
    ]);

    expect($test->starts_at)->toBeInstanceOf(\Carbon\CarbonInterface::class);
    expect($test->ends_at)->toBeInstanceOf(\Carbon\CarbonInterface::class);
});

it('casts duration_minutes to an integer', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestModelDeps();

    $test = CbtTest::factory()->create([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
        'duration_minutes' => '60', // deliberately a string
    ]);

    expect($test->duration_minutes)->toBeInt();
    expect($test->duration_minutes)->toBe(60);
});

it('can transition from draft to live to closed', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestModelDeps();

    $test = CbtTest::factory()->create([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
    ]);

    expect($test->status)->toBe('draft');

    $test->update(['status' => 'live']);
    expect($test->fresh()->status)->toBe('live');

    $test->update(['status' => 'closed']);
    expect($test->fresh()->status)->toBe('closed');
});