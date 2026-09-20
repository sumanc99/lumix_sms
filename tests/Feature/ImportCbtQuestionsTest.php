<?php

use App\Actions\GenerateCbtQuestionTemplateXlsx;
use App\Actions\ImportCbtQuestions;
use App\Models\AcademicSession;
use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\Course;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

const CBT_HEADER = 'Question,Type,Marks,Option A,Option B,Option C,Option D,Option E,Option F,Correct Answer';

function cbtImportScenario(): array
{
    Storage::fake('local');
    $school = School::factory()->create();
    $session = AcademicSession::factory()->current()->create(['school_id' => $school->id]);
    $course = Course::factory()->create(['school_id' => $school->id]);
    $lecturer = User::factory()->create(['school_id' => $school->id]);
    $lecturer->roles()->attach(Role::firstOrCreate(['name' => 'Lecturer']));
    $course->assignLecturers([$lecturer->id]);
    $cbt = CbtTest::factory()->create(['course_id' => $course->id, 'academic_session_id' => $session->id, 'created_by' => $lecturer->id, 'status' => 'draft']);

    return compact('school', 'session', 'course', 'lecturer', 'cbt');
}

function csvFile(array $lines, string $name = 'questions.csv'): string
{
    Storage::disk('local')->put("cbt-imports/{$name}", implode("\n", $lines));

    return "cbt-imports/{$name}";
}

function xlsxFile(array $rows, string $name = 'questions.xlsx'): string
{
    $path = Storage::disk('local')->path("cbt-imports/{$name}");
    @mkdir(dirname($path), 0777, true);

    $writer = new Writer;
    $writer->openToFile($path);
    foreach ($rows as $row) {
        $writer->addRow(Row::fromValues($row));
    }
    $writer->close();

    return "cbt-imports/{$name}";
}

it('imports multiple-choice and true/false questions with options, correct answers and marks (CSV)', function () {
    ['cbt' => $cbt, 'lecturer' => $lecturer] = cbtImportScenario();

    $summary = app(ImportCbtQuestions::class)->handle($cbt, $lecturer, csvFile([
        CBT_HEADER,
        'What is 2 + 2?,mcq,2,3,4,5,6,,,B',
        'The sky is green.,true_false,1,,,,,,,False',
        'Capital of France?,,,London,Paris,Rome,,,,paris',
    ]));

    $questions = $cbt->questions()->with('options')->orderBy('order')->get();

    expect($summary)->toMatchArray(['imported' => 3, 'failed' => 0, 'skipped' => 0, 'errors' => []])
        ->and($questions->pluck('question_text')->all())->toBe(['What is 2 + 2?', 'The sky is green.', 'Capital of France?'])
        ->and($questions->pluck('type')->all())->toBe(['mcq', 'true_false', 'mcq'])
        ->and($questions->pluck('marks')->all())->toBe([2, 1, 1])
        ->and($questions[0]->options->pluck('option_text')->all())->toBe(['3', '4', '5', '6'])
        ->and($questions[0]->options->firstWhere('is_correct', true)->option_text)->toBe('4')
        ->and($questions[1]->options->pluck('option_text', 'is_correct')->all())->toBe([0 => 'True', 1 => 'False'])
        ->and($questions[2]->options->firstWhere('is_correct', true)->option_text)->toBe('Paris')
        ->and($cbt->fresh()->readinessProblems())->toBe([]);
});

it('reads Excel files too, with flexible column headings, and continues after existing questions', function () {
    ['cbt' => $cbt, 'lecturer' => $lecturer] = cbtImportScenario();
    CbtQuestion::factory()->create(['cbt_test_id' => $cbt->id, 'order' => 7]);

    $summary = app(ImportCbtQuestions::class)->handle($cbt, $lecturer, xlsxFile([
        ['question text', 'question type', 'score', 'option_a', 'OPTION B', 'correct answer'],
        ['Is water wet?', 'TF', 3, '', '', 'yes'],
        ['Pick the odd one', 'multiple choice', '2', 'Cat', 'Dog', 'A'],
    ]));

    $orders = $cbt->questions()->orderBy('order')->pluck('order', 'question_text')->all();

    expect($summary['imported'])->toBe(2)
        ->and($orders['Is water wet?'])->toBe(8)->and($orders['Pick the odd one'])->toBe(9)
        ->and($cbt->questions()->where('question_text', 'Is water wet?')->first()->marks)->toBe(3);
});

it('reports each problem with its row number and imports only the valid rows', function () {
    ['cbt' => $cbt, 'lecturer' => $lecturer] = cbtImportScenario();

    $summary = app(ImportCbtQuestions::class)->handle($cbt, $lecturer, csvFile([
        CBT_HEADER,                                                   // row 1
        'Good question,mcq,1,A,B,,,,,A',                              // row 2  ok
        ',mcq,1,A,B,,,,,A',                                           // row 3  no question
        'Essay question,essay,5,,,,,,,',                              // row 4  unsupported type
        'Bad marks,mcq,0,A,B,,,,,A',                                  // row 5
        'One option,mcq,1,Only,,,,,,A',                               // row 6
        'Wrong answer,mcq,1,A,B,,,,,Z',                               // row 7
        'Two answers,mcq,1,A,B,C,,,,A;B',                             // row 8
        'Bad tf,true_false,1,,,,,,,maybe',                            // row 9
        'Same options,mcq,1,A,a,,,,,A',                               // row 10
        'Missing answer,mcq,1,A,B,,,,,',                              // row 11
        'Second good,true_false,2,,,,,,,true',                        // row 12 ok
    ]));

    expect($summary['imported'])->toBe(2)->and($summary['failed'])->toBe(9)
        ->and($summary['errors'])->toBe([
            'Row 3: the question text is empty.',
            'Row 4: the type "essay" is not supported yet. Use mcq or true_false.',
            'Row 5: marks must be a whole number from 1 to 100 (found "0").',
            'Row 6: a multiple-choice question needs at least two options.',
            'Row 7: the correct answer "Z" is not one of the options.',
            'Row 8: only one correct answer is supported.',
            'Row 9: the correct answer for a true/false question must be True or False (found "maybe").',
            'Row 10: two options have the same text.',
            'Row 11: the correct answer is empty.',
        ])
        ->and($cbt->questions()->pluck('question_text')->all())->toBe(['Good question', 'Second good']);
});

it('keeps row numbers right when the file has blank rows', function () {
    ['cbt' => $cbt, 'lecturer' => $lecturer] = cbtImportScenario();

    $summary = app(ImportCbtQuestions::class)->handle($cbt, $lecturer, xlsxFile([
        ['Question', 'Type', 'Marks', 'Option A', 'Option B', 'Correct Answer'],
        ['First', 'mcq', 1, 'A', 'B', 'A'],
        ['  '],   // looks blank to the reader but still occupies row 3
        ['  '],   // row 4
        ['After the gap', 'mcq', 1, 'A', '', 'A'],   // row 5: only one option
    ]));

    expect($summary['errors'])->toBe(['Row 5: a multiple-choice question needs at least two options.']);
});

it('skips questions already in the CBT and repeats within the file, so a corrected file can be uploaded again', function () {
    ['cbt' => $cbt, 'lecturer' => $lecturer] = cbtImportScenario();
    $importer = app(ImportCbtQuestions::class);

    $importer->handle($cbt, $lecturer, csvFile([CBT_HEADER, 'What is 2 + 2?,mcq,1,3,4,,,,,B', 'Broken row,mcq,1,A,,,,,,A']));

    $summary = $importer->handle($cbt, $lecturer, csvFile([
        CBT_HEADER,
        'what is 2+2?,mcq,1,3,4,,,,,B',            // already there (case and spacing ignored)
        'Broken row,mcq,1,A,B,,,,,A',              // now corrected
        'New one,mcq,1,A,B,,,,,A',
        'NEW ONE,mcq,1,A,B,,,,,A',                 // repeat inside the file
    ], 'second.csv'));

    expect($summary)->toMatchArray(['imported' => 2, 'failed' => 1, 'skipped' => 1])
        ->and($summary['errors'])->toBe(['Row 5: the same question as row 4.'])
        ->and($cbt->questions()->count())->toBe(3);
});

it('rejects a file that cannot be used at all, changing nothing', function () {
    ['cbt' => $cbt, 'lecturer' => $lecturer] = cbtImportScenario();
    $importer = app(ImportCbtQuestions::class);

    expect(fn () => $importer->handle($cbt, $lecturer, csvFile([CBT_HEADER])))->toThrow(DomainException::class, 'no question rows')
        ->and(fn () => $importer->handle($cbt, $lecturer, csvFile(['Prompt,Right', 'Q?,A'])))->toThrow(DomainException::class, 'missing the "question" column')
        ->and(fn () => $importer->handle($cbt, $lecturer, csvFile([CBT_HEADER, ...array_fill(0, 501, 'Q,mcq,1,A,B,,,,,A')])))->toThrow(DomainException::class, 'at most 500')
        ->and(fn () => $importer->handle($cbt, $lecturer, 'cbt-imports/notes.txt'))->toThrow(DomainException::class, 'Excel (.xlsx) or CSV')
        ->and($cbt->questions()->count())->toBe(0);
});

it('only lets a lecturer assigned to the course import, and only while the CBT is a draft', function () {
    ['cbt' => $cbt, 'lecturer' => $lecturer, 'school' => $school, 'course' => $course] = cbtImportScenario();
    $file = csvFile([CBT_HEADER, 'Q?,mcq,1,A,B,,,,,A']);

    $stranger = User::factory()->create(['school_id' => $school->id]);
    $stranger->roles()->attach(Role::firstWhere('name', 'Lecturer'));
    $officer = User::factory()->create(['school_id' => $school->id]);
    $officer->roles()->attach(Role::firstOrCreate(['name' => 'Exam Officer']));
    $importer = app(ImportCbtQuestions::class);

    expect(fn () => $importer->handle($cbt, $stranger, $file))->toThrow(AuthorizationException::class)
        ->and(fn () => $importer->handle($cbt, $officer, $file))->toThrow(AuthorizationException::class);

    $course->assignLecturers([$lecturer->id, $stranger->id]);   // a co-lecturer may
    expect($importer->handle($cbt, $stranger, $file)['imported'])->toBe(1);

    $cbt->update(['status' => 'pending_review']);
    expect(fn () => $importer->handle($cbt, $lecturer, csvFile([CBT_HEADER, 'Another?,mcq,1,A,B,,,,,A'], 'b.csv')))->toThrow(AuthorizationException::class)
        ->and($cbt->questions()->count())->toBe(1);
});

it('inserts a large file in a fixed number of queries', function () {
    ['cbt' => $cbt, 'lecturer' => $lecturer] = cbtImportScenario();
    $lines = [CBT_HEADER, ...array_map(fn (int $n) => "Question {$n},mcq,1,A,B,C,D,,,C", range(1, 300))];
    $file = csvFile($lines);

    DB::enableQueryLog();
    $summary = app(ImportCbtQuestions::class)->handle($cbt, $lecturer, $file);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($summary['imported'])->toBe(300)->and($queries)->toBeLessThanOrEqual(12)
        ->and(DB::table('cbt_options')->count())->toBe(1200);
});

it('provides a template whose heading row matches what the import expects', function () {
    ['cbt' => $cbt, 'lecturer' => $lecturer] = cbtImportScenario();

    $path = app(GenerateCbtQuestionTemplateXlsx::class)->handle();
    $zip = new ZipArchive;
    $zip->open($path);
    $names = $zip->getFromName('xl/workbook.xml');
    $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    unlink($path);

    expect($names)->toContain('Questions')->toContain('Instructions')
        ->and($sheet)->toContain('Correct Answer')->toContain('Option F')
        // a heading-only template has no rows to import
        ->and(fn () => app(ImportCbtQuestions::class)->handle($cbt, $lecturer, xlsxFile([GenerateCbtQuestionTemplateXlsx::HEADINGS])))->toThrow(DomainException::class, 'no question rows');
});
