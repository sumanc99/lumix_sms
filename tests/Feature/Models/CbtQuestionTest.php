<?php

use App\Models\CbtTest;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function setupCbtQuestionDeps(): array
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

    return compact('school', 'faculty', 'department', 'course', 'lecturer', 'cbtTest');
}

it('creates the cbt_questions table with expected columns', function () {
    expect(Schema::hasTable('cbt_questions'))->toBeTrue();

    foreach (['cbt_test_id', 'question_text', 'type', 'marks', 'order'] as $column) {
        expect(Schema::hasColumn('cbt_questions', $column))->toBeTrue("Missing column: {$column}");
    }
});

it('defaults type to mcq', function () {
    ['cbtTest' => $cbtTest] = setupCbtQuestionDeps();

    DB::table('cbt_questions')->insert([
        'cbt_test_id' => $cbtTest->id,
        'question_text' => 'What is 2 + 2?',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('cbt_questions')->where('question_text', 'What is 2 + 2?')->first();

    expect($row->type)->toBe('mcq');
});

it('only allows mcq, true_false, or essay as type', function () {
    ['cbtTest' => $cbtTest] = setupCbtQuestionDeps();

    expect(fn () => DB::table('cbt_questions')->insert([
        'cbt_test_id' => $cbtTest->id,
        'question_text' => 'Invalid type question',
        'type' => 'fill_in_blank',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(Illuminate\Database\QueryException::class);
});

it('defaults marks to 1 and order to 0', function () {
    ['cbtTest' => $cbtTest] = setupCbtQuestionDeps();

    DB::table('cbt_questions')->insert([
        'cbt_test_id' => $cbtTest->id,
        'question_text' => 'Default marks and order',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('cbt_questions')->where('question_text', 'Default marks and order')->first();

    expect((int) $row->marks)->toBe(1);
    expect((int) $row->order)->toBe(0);
});

it('stores custom marks and order correctly', function () {
    ['cbtTest' => $cbtTest] = setupCbtQuestionDeps();

    DB::table('cbt_questions')->insert([
        'cbt_test_id' => $cbtTest->id,
        'question_text' => 'Weighted question',
        'marks' => 5,
        'order' => 3,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('cbt_questions')->where('question_text', 'Weighted question')->first();

    expect((int) $row->marks)->toBe(5);
    expect((int) $row->order)->toBe(3);
});

it('deletes questions when the parent cbt test is deleted', function () {
    ['cbtTest' => $cbtTest] = setupCbtQuestionDeps();

    DB::table('cbt_questions')->insert([
        'cbt_test_id' => $cbtTest->id,
        'question_text' => 'Cascade test question',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $cbtTest->delete();

    expect(DB::table('cbt_questions')->where('cbt_test_id', $cbtTest->id)->count())->toBe(0);
});