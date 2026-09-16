<?php

use App\Models\CbtTest;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function setupCbtAttemptDeps(): array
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
    $cbtTest = CbtTest::factory()->create([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
    ]);
    $student = Student::factory()->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
    ]);

    return compact('school', 'faculty', 'department', 'course', 'lecturer', 'cbtTest', 'student');
}

it('creates the cbt_attempts table with expected columns', function () {
    expect(Schema::hasTable('cbt_attempts'))->toBeTrue();

    foreach (['cbt_test_id', 'student_id', 'started_at', 'submitted_at', 'status', 'score'] as $column) {
        expect(Schema::hasColumn('cbt_attempts', $column))->toBeTrue("Missing column: {$column}");
    }
});

it('defaults status to in_progress', function () {
    ['cbtTest' => $cbtTest, 'student' => $student] = setupCbtAttemptDeps();

    DB::table('cbt_attempts')->insert([
        'cbt_test_id' => $cbtTest->id,
        'student_id' => $student->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('cbt_attempts')
        ->where('cbt_test_id', $cbtTest->id)
        ->where('student_id', $student->id)
        ->first();

    expect($row->status)->toBe('in_progress');
});

it('only allows in_progress, submitted, or auto_submitted as status', function () {
    ['cbtTest' => $cbtTest, 'student' => $student] = setupCbtAttemptDeps();

    expect(fn () => DB::table('cbt_attempts')->insert([
        'cbt_test_id' => $cbtTest->id,
        'student_id' => $student->id,
        'status' => 'cancelled',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(Illuminate\Database\QueryException::class);
});

it('prevents a student from having more than one attempt on the same test', function () {
    ['cbtTest' => $cbtTest, 'student' => $student] = setupCbtAttemptDeps();

    DB::table('cbt_attempts')->insert([
        'cbt_test_id' => $cbtTest->id,
        'student_id' => $student->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('cbt_attempts')->insert([
        'cbt_test_id' => $cbtTest->id,
        'student_id' => $student->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(Illuminate\Database\QueryException::class);
});

it('allows the same student to attempt different tests', function () {
    ['cbtTest' => $cbtTestA, 'student' => $student, 'course' => $course, 'lecturer' => $lecturer] = setupCbtAttemptDeps();
    $cbtTestB = CbtTest::factory()->create([
        'course_id' => $course->id,
        'created_by' => $lecturer->id,
    ]);

    DB::table('cbt_attempts')->insert([
        'cbt_test_id' => $cbtTestA->id,
        'student_id' => $student->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('cbt_attempts')->insert([
        'cbt_test_id' => $cbtTestB->id,
        'student_id' => $student->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(DB::table('cbt_attempts')->where('student_id', $student->id)->count())->toBe(2);
});

it('allows started_at, submitted_at, and score to be nullable', function () {
    ['cbtTest' => $cbtTest, 'student' => $student] = setupCbtAttemptDeps();

    DB::table('cbt_attempts')->insert([
        'cbt_test_id' => $cbtTest->id,
        'student_id' => $student->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('cbt_attempts')
        ->where('cbt_test_id', $cbtTest->id)
        ->where('student_id', $student->id)
        ->first();

    expect($row->started_at)->toBeNull();
    expect($row->submitted_at)->toBeNull();
    expect($row->score)->toBeNull();
});

it('stores decimal scores accurately', function () {
    ['cbtTest' => $cbtTest, 'student' => $student] = setupCbtAttemptDeps();

    DB::table('cbt_attempts')->insert([
        'cbt_test_id' => $cbtTest->id,
        'student_id' => $student->id,
        'status' => 'submitted',
        'score' => 87.50,
        'submitted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('cbt_attempts')
        ->where('cbt_test_id', $cbtTest->id)
        ->where('student_id', $student->id)
        ->first();

    expect((float) $row->score)->toBe(87.50);
});

it('deletes the attempt when the parent cbt test is deleted', function () {
    ['cbtTest' => $cbtTest, 'student' => $student] = setupCbtAttemptDeps();

    DB::table('cbt_attempts')->insert([
        'cbt_test_id' => $cbtTest->id,
        'student_id' => $student->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $cbtTest->delete();

    expect(DB::table('cbt_attempts')->where('cbt_test_id', $cbtTest->id)->count())->toBe(0);
});

it('deletes the attempt when the student is deleted', function () {
    ['cbtTest' => $cbtTest, 'student' => $student] = setupCbtAttemptDeps();

    DB::table('cbt_attempts')->insert([
        'cbt_test_id' => $cbtTest->id,
        'student_id' => $student->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $student->delete();

    expect(DB::table('cbt_attempts')->where('student_id', $student->id)->count())->toBe(0);
});