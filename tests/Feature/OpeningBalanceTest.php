<?php

use App\Actions\Results\ActivateResultPolicyVersion;
use App\Actions\Results\CreateResultPolicyFromTemplate;
use App\Actions\Results\Engine\Attempt;
use App\Actions\Results\Engine\CumulativeCalculator;
use App\Actions\Results\Engine\Scaled;
use App\Actions\Results\GenerateOpeningBalanceXlsx;
use App\Actions\Results\GradingSchemeTemplates;
use App\Actions\Results\ImportOpeningBalances;
use App\Actions\Results\ResolveResultPolicy;
use App\Actions\Results\SaveGradingScheme;
use App\Actions\Results\SavePromotionRuleSet;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Department;
use App\Models\Level;
use App\Models\OpeningBalance;
use App\Models\OpeningBalanceChange;
use App\Models\OpeningBalanceFailedCourse;
use App\Models\ProgressionPath;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;

/**
 * A school with a Degree policy in force for 2026/2027 (University 5-point),
 * CSC and ACC departments, and students in them.
 *
 * @return array<string, mixed>
 */
function balanceSchool(): array
{
    $school = School::factory()->create();

    foreach (['100L', '200L', '300L'] as $i => $code) {
        Level::create(['school_id' => $school->id, 'code' => $code, 'name' => $code, 'programme_type' => 'degree', 'sort_order' => $i + 1]);
    }

    AcademicSession::factory()->current()->create(['school_id' => $school->id, 'academic_year' => '2026/2027', 'semester' => 'first']);
    $admin = User::factory()->create(['school_id' => $school->id, 'role' => UserRole::Admin, 'name' => 'Grace Admin']);

    $version = app(CreateResultPolicyFromTemplate::class)->handle($school->id, GradingSchemeTemplates::UNIVERSITY_5_POINT, 'degree', $admin);
    $schemes = app(SaveGradingScheme::class);
    $schemes->handle($school->id, $version->gradingScheme, $schemes->current($version->gradingScheme), true, $admin);
    $rules = app(SavePromotionRuleSet::class);
    $rules->handle($school->id, $version->promotionRuleSet, $rules->current($version->promotionRuleSet), true, $admin);
    app(ActivateResultPolicyVersion::class)->handle($version, '2026/2027', $admin);

    $department = fn (string $code) => Department::factory()->create(['school_id' => $school->id, 'programme_type' => 'degree', 'code' => $code, 'name' => "Dept {$code}"]);
    [$csc, $acc, $eee] = [$department('CSC'), $department('ACC'), $department('EEE')];
    $student = fn (Department $department, string $matric, string $level = '200L', array $extra = []) => Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'matric_number' => $matric, 'level' => $level, 'name' => "Student {$matric} {$department->code}", ...$extra]);
    $course = fn (Department $department, string $code, int $units = 2) => Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, 'code' => $code, 'credit_units' => $units, 'level_code' => '100L']);

    return [
        'school' => $school, 'admin' => $admin, 'csc' => $csc, 'acc' => $acc, 'eee' => $eee,
        'ada' => $student($csc, 'M/001'), 'bola' => $student($acc, 'M/002'), 'shared_csc' => $student($csc, 'M/099'), 'shared_acc' => $student($acc, 'M/099'),
        'emeka' => $student($eee, 'M/003'),
        'gst_csc' => $course($csc, 'GST101'), 'gst_acc' => $course($acc, 'GST 101'), 'csc201' => $course($csc, 'CSC201', 3),
        'student' => $student, 'course' => $course,
    ];
}

/**
 * @param  array<int, array<int, mixed>>  $balances  rows without the heading
 * @param  array<int, array<int, mixed>>  $outstanding
 */
function balanceFile(array $balances, array $outstanding = []): string
{
    $path = tempnam(sys_get_temp_dir(), 'ob').'.xlsx';
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->getCurrentSheet()->setName('Balances');
    $writer->addRow(Row::fromValues(ImportOpeningBalances::BALANCE_COLUMNS));

    foreach ($balances as $row) {
        $writer->addRow(Row::fromValues($row));
    }

    $writer->addNewSheetAndMakeItCurrent()->setName('Outstanding courses');
    $writer->addRow(Row::fromValues(ImportOpeningBalances::OUTSTANDING_COLUMNS));

    foreach ($outstanding as $row) {
        $writer->addRow(Row::fromValues($row));
    }

    $writer->close();

    return $path;
}

function importBalances(array $setup, string $path, ?string $reason = null): array
{
    return app(ImportOpeningBalances::class)->handle($setup['school']->id, $setup['admin'], $path, 'balances.xlsx', $reason);
}

/**
 * @param  array<int, array{message: string}>  $entries
 */
function messages(array $entries): string
{
    return implode(' | ', array_column($entries, 'message'));
}

it('imports balances and outstanding courses, linking only courses that are certain, and records it', function () {
    $setup = balanceSchool();

    // numbers as Excel numbers (90.0, 3.0), as a spreadsheet program saves them
    $result = importBalances($setup, balanceFile(
        [['M/001', '', 30.0, 27.0, 90.0, 3.0], ['M/002', 'ACC', 20, 20, 70, '3.60']],
        [['M/001', '', 'gst 101', 2, 0]],
    ));

    $ada = OpeningBalance::query()->where('student_id', $setup['ada']->id)->sole();
    $course = $ada->failedCourses()->sole();

    expect($result['imported'])->toBeTrue()
        ->and($result['errors'])->toBe([])
        ->and($ada->only(['ctcr', 'ctce', 'cgpa_matches']))->toBe(['ctcr' => 30, 'ctce' => 27, 'cgpa_matches' => true])
        ->and($ada->ctgp)->toEqual(90)
        ->and($course->only(['course_code', 'normalised_code', 'match_status', 'course_id']))->toBe(['course_code' => 'gst 101', 'normalised_code' => 'GST101', 'match_status' => 'matched', 'course_id' => $setup['gst_csc']->id])
        // 70 / 20 = 3.50, not the 3.60 given
        ->and(OpeningBalance::query()->where('student_id', $setup['bola']->id)->value('cgpa_matches'))->toBeFalse()
        ->and(messages($result['warnings']))->toContain('The CGPA given (3.60) is not CTGP ÷ CTCR (3.50)')
        ->and(OpeningBalanceChange::query()->where('student_id', $setup['ada']->id)->sole()->only(['action', 'changed_by']))->toBe(['action' => 'imported', 'changed_by' => 'Grace Admin'])
        ->and($result['import']->only(['balances_count', 'courses_count', 'warnings_count']))->toBe(['balances_count' => 2, 'courses_count' => 1, 'warnings_count' => 1]);
});

it('hands the engine a balance whose linked fail a later pass replaces', function () {
    $setup = balanceSchool();
    importBalances($setup, balanceFile([['M/001', '', 30, 27, 90, 3]], [['M/001', '', 'GST101', 2, 0]]));

    $opening = OpeningBalance::query()->where('student_id', $setup['ada']->id)->sole()->toEngine();
    $scale = app(ResolveResultPolicy::class)->snapshot($setup['school']->id, 'degree', '2026/2027')->scale;
    $retake = new Attempt($setup['gst_csc']->repeatKey(), 'GST101', 2, Scaled::parse('4', Scaled::POINT), true, 1);

    // (90 - 0 + 8) / (30 - 2 + 2)
    expect(Scaled::format((new CumulativeCalculator($scale))->totals($opening, [$retake], 'latest')->gpa, Scaled::POINT))->toBe('3.27');
});

it('saves nothing when any row is wrong, and says what and where', function () {
    $setup = balanceSchool();

    $result = importBalances($setup, balanceFile(
        [
            ['M/001', '', 30, 27, 90, ''],      // fine on its own
            ['M/404', '', 10, 10, 30, ''],      // unknown matric
            ['M/099', '', 10, 10, 30, ''],      // shared matric, no department
            ['M/002', '', 10, 12, 30, ''],      // CTCE > CTCR
            ['M/003', '', 10, 10, 51, ''],      // CTGP above 10 x 5
            ['M/001', '', 30, 27, 90, ''],      // Ada twice
            ['M/002', 'XYZ', 10, 10, 30, ''],   // unknown department code
            ['', '', 1, 1, 1, ''],              // no matric
            ['M/099', 'CSC', 'ten', 10, 30, ''], // not a number
            ['M/099', 'ACC', 0, 0, 0, ''],      // CTCR 0
        ],
        [
            ['M/001', '', 'GST101', 2, 0],
            ['M/001', '', 'gst 101', 2, 0],     // the same course twice
            ['M/001', '', 'CSC201', 3, 0],      // 5 units > 30 - 27
            ['M/002', '', 'GST101', 2, 0],      // Bola has no valid balance
        ],
    ));

    expect($result['imported'])->toBeFalse()
        ->and(OpeningBalance::count())->toBe(0)
        ->and(messages($result['errors']))
        ->toContain('No student has this matric number.')
        ->toContain('2 students share this matric number; add the Department code to say which.')
        ->toContain('CTCE (12) can\'t be more than CTCR (10).')
        ->toContain('CTGP (51.00) is more than CTCR × the maximum grade point (50.00).')
        ->toContain('is already on row 2; give each student one row.')
        ->toContain('No department has the code "XYZ".')
        ->toContain('Matric number is required.')
        ->toContain('CTCR must be a whole number (found "ten").')
        ->toContain('CTCR must be more than 0.')
        ->toContain('gst 101 is listed twice')
        ->toContain('the outstanding courses add up to 5 unit(s), more than CTCR − CTCE (3)')
        ->toContain('has no valid row on the Balances sheet');

    expect(collect($result['errors'])->firstWhere('message', 'No student has this matric number.'))->toMatchArray(['sheet' => 'Balances', 'row' => 3, 'matric' => 'M/404']);
});

it('tells the shared matric number apart by department code', function () {
    $setup = balanceSchool();

    $result = importBalances($setup, balanceFile([['M/099', 'acc', 10, 10, 40, '']]));

    expect($result['imported'])->toBeTrue()
        ->and(OpeningBalance::query()->sole()->student_id)->toBe($setup['shared_acc']->id);
});

it('links a code only when one course of the student\'s department has it, and suggests the rest', function () {
    $setup = balanceSchool();
    $setup['course']($setup['eee'], 'MTH101');

    importBalances($setup, balanceFile(
        [['M/002', '', 30, 20, 60, ''], ['M/003', '', 30, 20, 60, '']],
        [['M/002', '', 'CSC201', 3, 0], ['M/003', '', 'GST101', 2, 0], ['M/003', '', 'MTH999', 3, 0]],
    ));

    $status = fn (string $code) => OpeningBalanceFailedCourse::query()->where('normalised_code', $code)->sole();

    expect($status('CSC201')->only(['match_status', 'course_id', 'candidates']))->toBe(['match_status' => 'other_department', 'course_id' => null, 'candidates' => [$setup['csc201']->id]])
        ->and($status('GST101')->match_status)->toBe('ambiguous')
        ->and($status('GST101')->candidates)->toEqualCanonicalizing([$setup['gst_csc']->id, $setup['gst_acc']->id])
        ->and($status('MTH999')->only(['match_status', 'candidates']))->toBe(['match_status' => 'not_found', 'candidates' => [Course::query()->where('code', 'MTH101')->value('id')]]);
});

it('warns, without stopping, about units, grade points and new students', function () {
    $setup = balanceSchool();
    $path = ProgressionPath::factory()->create(['school_id' => $setup['school']->id]);
    $path->setLevels(['100L', '200L', '300L']);
    $setup['csc']->update(['progression_path_id' => $path->id]);
    $fresher = $setup['student']($setup['csc'], 'M/100', '100L');

    $result = importBalances($setup, balanceFile(
        [['M/001', '', 30, 25, 80, ''], ['M/100', '', 10, 10, 40, '']],
        [['M/001', '', 'CSC201', 2, 0], ['M/001', '', 'GST101', 2, 2]],
    ));

    expect($result['imported'])->toBeTrue()
        ->and(messages($result['warnings']))
        ->toContain('CSC201: 2 unit(s) given, but the Lumix course has 3.')
        ->toContain('GST101: grade point 2.00 is not the grade point of a fail grade.')
        ->toContain("{$fresher->name} is on 100L, the first level of their path");
});

it('refuses students who are not active or have no level, and a programme with no policy in force', function () {
    $setup = balanceSchool();
    $setup['ada']->update(['academic_status' => Student::GRADUATED]);
    $diploma = Department::factory()->create(['school_id' => $setup['school']->id, 'programme_type' => 'diploma', 'code' => 'SLT']);
    Level::create(['school_id' => $setup['school']->id, 'code' => 'D1', 'name' => 'D1', 'programme_type' => 'diploma', 'sort_order' => 9]);
    $setup['student']($diploma, 'D/001', 'D1');
    $setup['student']($setup['csc'], 'M/200', '100L')->update(['level' => null]);

    $errors = messages(importBalances($setup, balanceFile([['M/001', '', 10, 10, 30, ''], ['D/001', '', 10, 10, 30, ''], ['M/200', '', 10, 10, 30, '']]))['errors']);

    expect($errors)->toContain('is graduated; opening balances are only for active students with a level.')
        ->toContain('is not on any level')
        ->toContain('No result policy is in force for Diploma in 2026/2027');
});

it('replaces an existing balance only with a reason, and never a locked one', function () {
    $setup = balanceSchool();
    importBalances($setup, balanceFile([['M/001', '', 30, 27, 90, '']], [['M/001', '', 'GST101', 2, 0]]));
    $file = balanceFile([['M/001', '', 40, 37, 120, '']]);

    expect(messages(importBalances($setup, $file)['errors']))->toContain('1 student(s) in this file already have an opening balance, which this import would replace. Give a reason');

    importBalances($setup, $file, 'Registry sent corrected totals');
    $balance = OpeningBalance::query()->sole();
    $change = OpeningBalanceChange::query()->latest('id')->first();

    expect($balance->ctcr)->toBe(40)
        ->and($balance->failedCourses()->count())->toBe(0)
        ->and($change->only(['action', 'reason']))->toBe(['action' => 'replaced', 'reason' => 'Registry sent corrected totals'])
        ->and($change->old_values['outstanding'])->toBe(['GST101 (2 units, 0.00) → GST101'])
        ->and($change->new_values['ctcr'])->toBe(40);

    $balance->update(['locked_at' => now()]);

    expect(messages(importBalances($setup, $file, 'again')['errors']))->toContain('opening balance is locked');
});

it('refuses a file without the template\'s sheets or columns', function () {
    $setup = balanceSchool();
    $path = tempnam(sys_get_temp_dir(), 'ob').'.xlsx';
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->getCurrentSheet()->setName('Balances');
    $writer->addRow(Row::fromValues(['Matric Number', 'CTCR']));
    $writer->close();

    expect(messages(importBalances($setup, $path)['errors']))
        ->toContain('Missing column(s): department code, ctce, ctgp, cgpa')
        ->toContain('The "Outstanding courses" sheet is missing.');
});

it('writes a template with both sheets and a report with errors and warnings tabs', function () {
    $sheets = function (string $path): array {
        $reader = new Reader;
        $reader->open($path);
        $found = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $found[$sheet->getName()][] = $row->toArray();
            }
        }

        $reader->close();

        return $found;
    };

    $template = $sheets(app(GenerateOpeningBalanceXlsx::class)->template());
    $report = $sheets(app(GenerateOpeningBalanceXlsx::class)->report(
        [['sheet' => 'Balances', 'row' => 3, 'matric' => 'M/404', 'message' => 'No student has this matric number.']],
        [],
    ));

    expect(array_keys($template))->toBe(['Balances', 'Outstanding courses', 'Instructions'])
        ->and($template['Balances'][0])->toBe(ImportOpeningBalances::BALANCE_COLUMNS)
        ->and($report['Errors'][1])->toBe(['Balances', 3, 'M/404', 'No student has this matric number.'])
        ->and($report['Warnings'][1][3])->toBe('No warnings.');
});

/**
 * Ada (CSC) with 30/27/90, CGPA 3.10 given (3.00 computed), and GST101 failed.
 */
function adaBalance(array $setup): OpeningBalance
{
    importBalances($setup, balanceFile([['M/001', '', 30, 27, 90, '3.10']], [['M/001', '', 'GST101', 2, 0], ['M/001', '', 'XYZ100', 1, 0]]));

    return OpeningBalance::query()->where('student_id', $setup['ada']->id)->sole();
}

function manageBalance(): App\Actions\Results\ManageOpeningBalance
{
    return app(App\Actions\Results\ManageOpeningBalance::class);
}

it('links an unmatched course to any course of the student\'s programme, and can undo it', function () {
    $setup = balanceSchool();
    $balance = adaBalance($setup);
    $unknown = $balance->failedCourses()->where('normalised_code', 'XYZ100')->sole();
    $diplomaCourse = Course::factory()->create(['school_id' => $setup['school']->id, 'department_id' => Department::factory()->create(['school_id' => $setup['school']->id, 'programme_type' => 'diploma'])->id]);

    manageBalance()->link($unknown, $setup['csc201']->id, $setup['admin']);

    expect($unknown->fresh()->only(['course_id', 'match_status', 'linked_by']))->toBe(['course_id' => $setup['csc201']->id, 'match_status' => 'linked', 'linked_by' => $setup['admin']->id])
        ->and($unknown->fresh()->toAttempt()->key)->toBe($setup['csc201']->repeatKey())
        ->and($balance->changes()->first()->new_values['outstanding'])->toContain('XYZ100 (1 units, 0.00) → CSC201')
        ->and(fn () => manageBalance()->link($unknown, $diplomaCourse->id, $setup['admin']))->toThrow(DomainException::class, 'not a course of the student\'s programme');

    manageBalance()->unlink($unknown->fresh(), 'Wrong course', $setup['admin']);

    expect($unknown->fresh()->only(['course_id', 'match_status']))->toBe(['course_id' => null, 'match_status' => 'unlinked'])
        ->and($unknown->fresh()->toAttempt()->key)->toBe("opening:{$unknown->id}")
        ->and($balance->changes()->first()->reason)->toBe('Wrong course');
});

it('records a review of a CGPA difference, which needs a note', function () {
    $setup = balanceSchool();
    $balance = adaBalance($setup);

    expect($balance->needsMismatchReview())->toBeTrue()
        ->and(fn () => manageBalance()->reviewMismatch($balance, ' ', $setup['admin']))->toThrow(DomainException::class, 'Say what you found');

    manageBalance()->reviewMismatch($balance, 'School rounded up; ours is right', $setup['admin']);

    expect($balance->fresh()->needsMismatchReview())->toBeFalse()
        ->and($balance->fresh()->mismatch_note)->toBe('School rounded up; ours is right')
        ->and($balance->changes()->first()->action)->toBe('reviewed');
});

it('edits the figures with a reason, redoing the CGPA check', function () {
    $setup = balanceSchool();
    $balance = adaBalance($setup);
    manageBalance()->reviewMismatch($balance, 'checked', $setup['admin']);

    manageBalance()->edit($balance, ['ctcr' => '31', 'ctce' => '28', 'ctgp' => '96.1', 'issued_cgpa' => '3.10'], 'Registry corrected CTGP', $setup['admin']);
    $balance->refresh();
    $change = $balance->changes()->first();

    expect($balance->only(['ctcr', 'ctce', 'cgpa_matches', 'mismatch_reviewed_at']))->toBe(['ctcr' => 31, 'ctce' => 28, 'cgpa_matches' => true, 'mismatch_reviewed_at' => null])
        ->and($change->only(['action', 'reason']))->toBe(['action' => 'edited', 'reason' => 'Registry corrected CTGP'])
        ->and([$change->old_values['ctgp'], $change->new_values['ctgp']])->toBe(['90.00', '96.10']);
});

it('refuses figures that don\'t add up, or an edit without a reason', function (array $figures, string $reason, string $problem) {
    $setup = balanceSchool();
    $balance = adaBalance($setup);

    expect(fn () => manageBalance()->edit($balance, $figures, $reason, $setup['admin']))->toThrow(DomainException::class, $problem)
        ->and($balance->fresh()->ctcr)->toBe(30);
})->with([
    'CTCE above CTCR' => [['ctcr' => '10', 'ctce' => '12', 'ctgp' => '30'], 'x', 'CTCE (12) can\'t be more than CTCR (10).'],
    'CTGP too high' => [['ctcr' => '10', 'ctce' => '10', 'ctgp' => '51'], 'x', 'CTGP is more than CTCR × the maximum grade point (50.00).'],
    'outstanding no longer fits' => [['ctcr' => '30', 'ctce' => '29', 'ctgp' => '90'], 'x', 'The outstanding courses add up to 3 unit(s), more than CTCR − CTCE (1).'],
    'not a number' => [['ctcr' => 'thirty', 'ctce' => '27', 'ctgp' => '90'], 'x', 'CTCR must be a whole number.'],
    'no reason' => [['ctcr' => '30', 'ctce' => '27', 'ctgp' => '90'], '', 'Give a reason'],
]);

it('adds an outstanding course matched like the import, and removes one', function () {
    $setup = balanceSchool();
    $balance = adaBalance($setup);
    $balance->update(['ctce' => 24]);

    $added = manageBalance()->addCourse($balance, 'csc 201', '3', '0', 'Missed from the file', $setup['admin']);

    expect($added->only(['course_code', 'match_status', 'course_id']))->toBe(['course_code' => 'csc 201', 'match_status' => 'matched', 'course_id' => $setup['csc201']->id])
        ->and(fn () => manageBalance()->addCourse($balance, 'CSC201', '3', '0', 'x', $setup['admin']))->toThrow(DomainException::class, 'CSC201 is already listed.')
        ->and(fn () => manageBalance()->addCourse($balance, 'MTH101', '2', '0', 'x', $setup['admin']))->toThrow(DomainException::class, 'would add up to 8 unit(s), more than CTCR − CTCE (6)');

    manageBalance()->removeCourse($added, 'Passed it after all', $setup['admin']);

    expect($balance->failedCourses()->count())->toBe(2)
        ->and($balance->changes()->first()->reason)->toBe('Passed it after all');
});

it('deletes a balance with a reason, keeping the history', function () {
    $setup = balanceSchool();
    $balance = adaBalance($setup);

    manageBalance()->delete($balance, 'Student is actually new', $setup['admin']);
    $change = OpeningBalanceChange::query()->latest('id')->first();

    expect(OpeningBalance::count())->toBe(0)
        ->and(OpeningBalanceFailedCourse::count())->toBe(0)
        ->and($change->only(['action', 'reason', 'student_id']))->toBe(['action' => 'deleted', 'reason' => 'Student is actually new', 'student_id' => $setup['ada']->id])
        ->and($change->old_values['ctcr'])->toBe(30);
});

it('refuses changes to a locked balance, but still lets a course be linked', function () {
    $setup = balanceSchool();
    $balance = adaBalance($setup);
    $balance->update(['locked_at' => now()]);
    $unknown = $balance->failedCourses()->where('normalised_code', 'XYZ100')->sole();

    expect(fn () => manageBalance()->edit($balance, ['ctcr' => '31', 'ctce' => '27', 'ctgp' => '90'], 'x', $setup['admin']))->toThrow(DomainException::class, 'locked')
        ->and(fn () => manageBalance()->addCourse($balance, 'MTH101', '1', '0', 'x', $setup['admin']))->toThrow(DomainException::class, 'locked')
        ->and(fn () => manageBalance()->delete($balance, 'x', $setup['admin']))->toThrow(DomainException::class, 'locked');

    manageBalance()->link($unknown, $setup['csc201']->id, $setup['admin']);

    expect($unknown->fresh()->match_status)->toBe('linked');
});
