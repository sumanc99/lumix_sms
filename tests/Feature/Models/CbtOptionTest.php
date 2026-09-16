<?php

use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function setupCbtOptionDeps(): array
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
    $question = CbtQuestion::factory()->create(['cbt_test_id' => $cbtTest->id]);

    return compact('school', 'faculty', 'department', 'course', 'lecturer', 'cbtTest', 'question');
}

it('creates the cbt_options table with expected columns', function () {
    expect(Schema::hasTable('cbt_options'))->toBeTrue();

    foreach (['cbt_question_id', 'option_text', 'is_correct', 'order'] as $column) {
        expect(Schema::hasColumn('cbt_options', $column))->toBeTrue("Missing column: {$column}");
    }
});

it('defaults is_correct to false and order to 0', function () {
    ['question' => $question] = setupCbtOptionDeps();

    DB::table('cbt_options')->insert([
        'cbt_question_id' => $question->id,
        'option_text' => 'Option A',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('cbt_options')->where('option_text', 'Option A')->first();

    expect((bool) $row->is_correct)->toBeFalse();
    expect((int) $row->order)->toBe(0);
});

it('stores multiple options for a single question with one marked correct', function () {
    ['question' => $question] = setupCbtOptionDeps();

    DB::table('cbt_options')->insert([
        ['cbt_question_id' => $question->id, 'option_text' => 'Paris', 'is_correct' => true, 'order' => 1, 'created_at' => now(), 'updated_at' => now()],
        ['cbt_question_id' => $question->id, 'option_text' => 'London', 'is_correct' => false, 'order' => 2, 'created_at' => now(), 'updated_at' => now()],
        ['cbt_question_id' => $question->id, 'option_text' => 'Berlin', 'is_correct' => false, 'order' => 3, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $options = DB::table('cbt_options')->where('cbt_question_id', $question->id)->get();
    $correct = $options->where('is_correct', 1);

    expect($options)->toHaveCount(3);
    expect($correct)->toHaveCount(1);
    expect($correct->first()->option_text)->toBe('Paris');
});

it('deletes options when the parent question is deleted', function () {
    ['question' => $question] = setupCbtOptionDeps();

    DB::table('cbt_options')->insert([
        'cbt_question_id' => $question->id,
        'option_text' => 'Cascade test option',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $question->delete();

    expect(DB::table('cbt_options')->where('cbt_question_id', $question->id)->count())->toBe(0);
});