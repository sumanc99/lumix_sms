<?php

use App\Models\AcademicSession;
use App\Models\CbtTest;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function cbtSession(Course $course): AcademicSession
{
    return AcademicSession::firstOrCreate(['school_id' => $course->school_id, 'name' => '2026/2027 - First Semester']);
}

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

    foreach (['course_id', 'academic_session_id', 'created_by', 'title', 'type', 'duration_minutes', 'starts_at', 'ends_at', 'status'] as $column) {
        expect(Schema::hasColumn('cbt_tests', $column))->toBeTrue("Missing column: {$column}");
    }
});

it('defaults status to draft', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestDeps();

    DB::table('cbt_tests')->insert([
        'course_id' => $course->id,
        'academic_session_id' => cbtSession($course)->id,
        'type' => 'test',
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
        'academic_session_id' => cbtSession($course)->id,
        'type' => 'test',
        'created_by' => $lecturer->id,
        'title' => 'Invalid Status Test',
        'duration_minutes' => 60,
        'status' => 'archived',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('allows starts_at and ends_at to be nullable', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestDeps();

    DB::table('cbt_tests')->insert([
        'course_id' => $course->id,
        'academic_session_id' => cbtSession($course)->id,
        'type' => 'test',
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
        'academic_session_id' => cbtSession($course)->id,
        'type' => 'test',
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
        'academic_session_id' => cbtSession($course)->id,
        'type' => 'test',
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
        'academic_session_id' => cbtSession($course)->id,
        'type' => 'test',
        'created_by' => $lecturer->id,
        'title' => 'Cascade Lecturer Test',
        'duration_minutes' => 60,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $lecturer->delete();

    expect(DB::table('cbt_tests')->where('created_by', $lecturer->id)->count())->toBe(0);
});

it('belongs to a course', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestDeps();

    $test = CbtTest::factory()->create([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
    ]);

    expect($test->course)->toBeInstanceOf(Course::class);
    expect($test->course->id)->toBe($course->id);
});

it('belongs to a creator', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestDeps();

    $test = CbtTest::factory()->create([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
    ]);

    expect($test->createdBy)->toBeInstanceOf(User::class);
    expect($test->createdBy->id)->toBe($lecturer->id);
});

it('defaults status to draft via factory', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestDeps();

    $test = CbtTest::factory()->create([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
    ]);

    expect($test->status)->toBe('draft');
});

it('can be created in a live state', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestDeps();

    $test = CbtTest::factory()->live()->create([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
    ]);

    expect($test->status)->toBe('live');
    expect($test->starts_at)->not->toBeNull();
    expect($test->ends_at)->not->toBeNull();
});

it('casts starts_at and ends_at to datetime', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestDeps();

    $test = CbtTest::factory()->create([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
        'starts_at' => now(),
        'ends_at' => now()->addHour(),
    ]);

    expect($test->starts_at)->toBeInstanceOf(CarbonInterface::class);
    expect($test->ends_at)->toBeInstanceOf(CarbonInterface::class);
});

it('casts duration_minutes to an integer', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestDeps();

    $test = CbtTest::factory()->create([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
        'duration_minutes' => '60', // deliberately a string
    ]);

    expect($test->duration_minutes)->toBeInt();
    expect($test->duration_minutes)->toBe(60);
});

it('can transition from draft to live to closed', function () {
    ['course' => $course, 'lecturer' => $lecturer] = setupCbtTestDeps();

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
