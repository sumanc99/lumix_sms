<?php

use App\Models\CbtOption;
use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function setupCbtAnswerDeps(): array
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
    $question = CbtQuestion::factory()->create(['cbt_test_id' => $cbtTest->id]);
    $option = CbtOption::factory()->create(['cbt_question_id' => $question->id]);

    $attemptId = DB::table('cbt_attempts')->insertGetId([
        'cbt_test_id' => $cbtTest->id,
        'student_id' => $student->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return compact(
        'school', 'faculty', 'department', 'course', 'lecturer',
        'cbtTest', 'student', 'question', 'option', 'attemptId'
    );
}

it('creates the cbt_answers table with expected columns', function () {
    expect(Schema::hasTable('cbt_answers'))->toBeTrue();

    foreach (['cbt_attempt_id', 'cbt_question_id', 'cbt_option_id', 'answer_text', 'is_correct', 'marks_awarded'] as $column) {
        expect(Schema::hasColumn('cbt_answers', $column))->toBeTrue("Missing column: {$column}");
    }
});

it('stores an mcq answer via cbt_option_id', function () {
    ['attemptId' => $attemptId, 'question' => $question, 'option' => $option] = setupCbtAnswerDeps();

    DB::table('cbt_answers')->insert([
        'cbt_attempt_id' => $attemptId,
        'cbt_question_id' => $question->id,
        'cbt_option_id' => $option->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('cbt_answers')
        ->where('cbt_attempt_id', $attemptId)
        ->where('cbt_question_id', $question->id)
        ->first();

    expect($row->cbt_option_id)->toBe($option->id);
    expect($row->answer_text)->toBeNull();
});

it('stores an essay answer via answer_text', function () {
    ['attemptId' => $attemptId, 'question' => $question] = setupCbtAnswerDeps();

    DB::table('cbt_answers')->insert([
        'cbt_attempt_id' => $attemptId,
        'cbt_question_id' => $question->id,
        'answer_text' => 'This is my essay response.',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('cbt_answers')
        ->where('cbt_attempt_id', $attemptId)
        ->where('cbt_question_id', $question->id)
        ->first();

    expect($row->answer_text)->toBe('This is my essay response.');
    expect($row->cbt_option_id)->toBeNull();
});

it('allows is_correct and marks_awarded to be null until graded', function () {
    ['attemptId' => $attemptId, 'question' => $question, 'option' => $option] = setupCbtAnswerDeps();

    DB::table('cbt_answers')->insert([
        'cbt_attempt_id' => $attemptId,
        'cbt_question_id' => $question->id,
        'cbt_option_id' => $option->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('cbt_answers')
        ->where('cbt_attempt_id', $attemptId)
        ->where('cbt_question_id', $question->id)
        ->first();

    expect($row->is_correct)->toBeNull();
    expect($row->marks_awarded)->toBeNull();
});

it('prevents duplicate answers for the same question in the same attempt (upsert safety)', function () {
    ['attemptId' => $attemptId, 'question' => $question, 'option' => $option] = setupCbtAnswerDeps();

    DB::table('cbt_answers')->insert([
        'cbt_attempt_id' => $attemptId,
        'cbt_question_id' => $question->id,
        'cbt_option_id' => $option->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('cbt_answers')->insert([
        'cbt_attempt_id' => $attemptId,
        'cbt_question_id' => $question->id,
        'cbt_option_id' => $option->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(Illuminate\Database\QueryException::class);
});

it('supports upserting an answer without creating a duplicate row', function () {
    ['attemptId' => $attemptId, 'question' => $question, 'option' => $option] = setupCbtAnswerDeps();

    // first sync attempt
    DB::table('cbt_answers')->upsert(
        [[
            'cbt_attempt_id' => $attemptId,
            'cbt_question_id' => $question->id,
            'cbt_option_id' => $option->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]],
        ['cbt_attempt_id', 'cbt_question_id'],
        ['cbt_option_id', 'updated_at']
    );

    // simulated retried/duplicate sync with a changed answer
    $newOption = CbtOption::factory()->create(['cbt_question_id' => $question->id]);

    DB::table('cbt_answers')->upsert(
        [[
            'cbt_attempt_id' => $attemptId,
            'cbt_question_id' => $question->id,
            'cbt_option_id' => $newOption->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]],
        ['cbt_attempt_id', 'cbt_question_id'],
        ['cbt_option_id', 'updated_at']
    );

    $rows = DB::table('cbt_answers')
        ->where('cbt_attempt_id', $attemptId)
        ->where('cbt_question_id', $question->id)
        ->get();

    expect($rows)->toHaveCount(1);
    expect($rows->first()->cbt_option_id)->toBe($newOption->id);
});

it('sets cbt_option_id to null when the option is deleted, without deleting the answer', function () {
    ['attemptId' => $attemptId, 'question' => $question, 'option' => $option] = setupCbtAnswerDeps();

    $answerId = DB::table('cbt_answers')->insertGetId([
        'cbt_attempt_id' => $attemptId,
        'cbt_question_id' => $question->id,
        'cbt_option_id' => $option->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('cbt_options')->where('id', $option->id)->delete();

    $row = DB::table('cbt_answers')->where('id', $answerId)->first();

    expect($row)->not->toBeNull();
    expect($row->cbt_option_id)->toBeNull();
});

it('deletes answers when the parent attempt is deleted', function () {
    ['attemptId' => $attemptId, 'question' => $question, 'option' => $option] = setupCbtAnswerDeps();

    DB::table('cbt_answers')->insert([
        'cbt_attempt_id' => $attemptId,
        'cbt_question_id' => $question->id,
        'cbt_option_id' => $option->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('cbt_attempts')->where('id', $attemptId)->delete();

    expect(DB::table('cbt_answers')->where('cbt_attempt_id', $attemptId)->count())->toBe(0);
});

it('deletes answers when the parent question is deleted', function () {
    ['attemptId' => $attemptId, 'question' => $question, 'option' => $option] = setupCbtAnswerDeps();

    DB::table('cbt_answers')->insert([
        'cbt_attempt_id' => $attemptId,
        'cbt_question_id' => $question->id,
        'cbt_option_id' => $option->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $question->delete();

    expect(DB::table('cbt_answers')->where('cbt_question_id', $question->id)->count())->toBe(0);
});