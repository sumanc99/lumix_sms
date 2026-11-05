<?php

use App\Actions\Results\Engine\Attempt;
use App\Actions\Results\Engine\ClassBand;
use App\Actions\Results\Engine\ClassificationResolver;
use App\Actions\Results\Engine\CumulativeCalculator;
use App\Actions\Results\Engine\GpaCalculator;
use App\Actions\Results\Engine\GradeBand;
use App\Actions\Results\Engine\GradeCalculator;
use App\Actions\Results\Engine\GradingScale;
use App\Actions\Results\Engine\OpeningBalance;
use App\Actions\Results\Engine\OutstandingCourses;
use App\Actions\Results\Engine\PromotionEvaluator;
use App\Actions\Results\Engine\PromotionFacts;
use App\Actions\Results\Engine\PromotionRuleSnapshot;
use App\Actions\Results\Engine\RepeatAttemptSelector;
use App\Actions\Results\Engine\RoundingMode;
use App\Actions\Results\Engine\Scaled;
use App\Actions\Results\GradingSchemeTemplates;
use App\Actions\Results\PromotionRuleSetTemplates;

/**
 * A template's scale, built without the database.
 */
function templateScale(string $key, RoundingMode $gpaRounding = RoundingMode::HalfUp): GradingScale
{
    $template = GradingSchemeTemplates::all()[$key];

    return new GradingScale(
        courseTotal: Scaled::parse($template['course_total_score'], Scaled::SCORE),
        scorePrecision: $template['score_precision'],
        scoreRounding: RoundingMode::from($template['score_rounding']),
        maxGradePoint: Scaled::parse($template['max_grade_point'], Scaled::POINT),
        resultDecimals: $template['result_decimals'],
        resultRounding: $gpaRounding,
        bands: array_map(fn (array $band): GradeBand => new GradeBand($band['label'], Scaled::parse($band['min_score'], Scaled::SCORE), Scaled::parse($band['max_score'], Scaled::SCORE), Scaled::parse($band['grade_point'], Scaled::POINT), $band['is_pass']), $template['bands']),
    );
}

/**
 * @return array<int, ClassBand>
 */
function templateClasses(string $key): array
{
    return array_map(fn (array $class): ClassBand => new ClassBand($class['kind'], $class['label'], Scaled::parse($class['min_cgpa'], Scaled::POINT), Scaled::parse($class['max_cgpa'], Scaled::POINT)), GradingSchemeTemplates::all()[$key]['classification_bands']);
}

/**
 * An attempt with a grade point given directly, e.g. att('CSC101', 3, '4', 1).
 */
function att(string $code, int $units, string $gradePoint, int $order, ?bool $pass = null, bool $elective = false, ?string $key = null, bool $opening = false): Attempt
{
    $point = Scaled::parse($gradePoint, Scaled::POINT);

    return new Attempt($key ?? "course:{$code}", $code, $units, $point, $pass ?? $point > 0, $order, $elective, $opening);
}

function gpa(?int $value): ?string
{
    return $value === null ? null : Scaled::format($value, Scaled::POINT);
}

const UNIVERSITY = GradingSchemeTemplates::UNIVERSITY_5_POINT;
const POLYTECHNIC = GradingSchemeTemplates::POLYTECHNIC_4_POINT;

it('rounds a GPA of exactly 2.425 by the scheme\'s rule', function (RoundingMode $mode, string $expected) {
    // polytechnic: 28 units of C (2.75) + 10 units of E (2.00) + 2 units of F = 97 points over 40 units
    $attempts = [
        att('A', 7, '2.75', 1), att('B', 7, '2.75', 1), att('C', 7, '2.75', 1), att('D', 7, '2.75', 1),
        att('E', 5, '2.00', 1), att('F', 5, '2.00', 1), att('G', 2, '0', 1),
    ];

    $totals = (new GpaCalculator(templateScale(POLYTECHNIC, $mode)))->semester($attempts);

    expect([$totals->registeredUnits, $totals->earnedUnits, $totals->failedUnits(), Scaled::format($totals->gradePoints, Scaled::POINT)])->toBe([40, 38, 2, '97.00'])
        ->and(gpa($totals->gpa))->toBe($expected);
})->with([
    'half up' => [RoundingMode::HalfUp, '2.43'],
    'half to even' => [RoundingMode::HalfEven, '2.42'],
    'down' => [RoundingMode::Down, '2.42'],
    'up' => [RoundingMode::Up, '2.43'],
]);

it('has no GPA, not 0.00, when no units count', function () {
    $totals = (new GpaCalculator(templateScale(UNIVERSITY)))->semester([]);

    expect($totals->gpa)->toBeNull()->and($totals->registeredUnits)->toBe(0);
});

it('counts every course of the semester in its GPA, electives and repeats included', function () {
    $totals = (new GpaCalculator(templateScale(UNIVERSITY)))->semester([
        att('CSC201', 3, '4', 2), att('CSC205', 2, '5', 2, elective: true), att('CSC101', 3, '0', 2),
    ]);

    // (12 + 10 + 0) / 8 = 2.75
    expect(gpa($totals->gpa))->toBe('2.75')->and($totals->earnedUnits)->toBe(5);
});

it('works out CGPA from running totals, not by averaging GPAs', function () {
    $scale = templateScale(UNIVERSITY);
    $first = [att('A', 10, '5', 1)];
    $second = [att('B', 30, '2', 2)];

    expect(gpa((new GpaCalculator($scale))->semester($first)->gpa))->toBe('5.00')
        ->and(gpa((new GpaCalculator($scale))->semester($second)->gpa))->toBe('2.00')
        // (50 + 60) / 40 = 2.75; the average of the two GPAs would be 3.50
        ->and(gpa((new CumulativeCalculator($scale))->totals(null, [...$first, ...$second], 'latest')->gpa))->toBe('2.75');
});

it('counts a repeated course by the policy: latest, best, or every attempt', function (string $policy, string $cgpa, int $units) {
    // CSC101 B (4) first, then retaken and got C (3); CSC102 A all along
    $attempts = [att('CSC101', 3, '4', 1), att('CSC102', 3, '5', 1), att('CSC101', 3, '3', 2)];

    $totals = (new CumulativeCalculator(templateScale(UNIVERSITY)))->totals(null, $attempts, $policy);

    expect(gpa($totals->gpa))->toBe($cgpa)->and($totals->registeredUnits)->toBe($units);
})->with([
    'latest' => ['latest', '4.00', 6],        // (9 + 15) / 6
    'highest' => ['highest', '4.50', 6],      // (12 + 15) / 6
    'all attempts' => ['all_attempts', '4.00', 9], // (12 + 15 + 9) / 9
]);

it('treats equivalent courses as one course when counting repeats', function () {
    // failed the CSC department's GST101, passed the ACC department's: same group
    $attempts = [att('GST101-CSC', 2, '0', 1, key: 'group:7'), att('GST101-ACC', 2, '3', 2, key: 'group:7')];

    $totals = (new CumulativeCalculator(templateScale(UNIVERSITY)))->totals(null, $attempts, 'latest');

    expect($totals->registeredUnits)->toBe(2)->and(gpa($totals->gpa))->toBe('3.00')
        ->and((new OutstandingCourses)->of($attempts, true))->toBe([]);
});

it('takes a replaced opening-balance fail back out of the carried-in totals', function (string $policy, int $units, int $earned, string $cgpa) {
    // brought in: 30 units, 27 earned, 90 points, with GST101 (3 units, F) still failed inside them
    $opening = new OpeningBalance(30, 27, Scaled::parse('90', Scaled::POINT), [att('GST101', 3, '0', 0, key: 'group:1', opening: true)]);
    $retake = att('GST101', 3, '3', 1, key: 'group:1');

    $totals = (new CumulativeCalculator(templateScale(UNIVERSITY)))->totals($opening, [$retake], $policy);

    expect([$totals->registeredUnits, $totals->earnedUnits, gpa($totals->gpa)])->toBe([$units, $earned, $cgpa]);
})->with([
    'latest replaces the fail' => ['latest', 30, 30, '3.30'],     // 99 / 30
    'every attempt keeps it' => ['all_attempts', 33, 30, '3.00'], // 99 / 33
]);

it('only counts attempts up to the semester being worked out, so a later retake never changes an earlier semester', function () {
    $calculator = new CumulativeCalculator(templateScale(UNIVERSITY));
    $first = [att('CSC101', 3, '0', 1), att('CSC102', 3, '4', 1)];
    $retake = att('CSC101', 3, '5', 2);

    expect(gpa($calculator->totals(null, $first, 'latest')->gpa))->toBe('2.00')
        ->and(gpa($calculator->totals(null, [...$first, $retake], 'latest')->gpa))->toBe('4.50');
});

it('lists courses failed and not passed since, with failed electives only when the policy says', function () {
    $attempts = [
        att('GST101', 2, '0', 0, key: 'ob:1', opening: true), // brought in, never retaken
        att('CSC101', 3, '0', 1), att('CSC101', 3, '3', 2),   // failed then passed
        att('CSC105', 2, '0', 1, elective: true),             // failed elective
        att('CSC201', 3, '0', 1), att('CSC201', 4, '0', 2),   // failed twice: units of the latest
    ];

    $codes = fn (array $outstanding): array => array_map(fn (Attempt $attempt): string => "{$attempt->code}/{$attempt->units}", $outstanding);

    expect($codes((new OutstandingCourses)->of($attempts, true)))->toBe(['GST101/2', 'CSC105/2', 'CSC201/4'])
        ->and($codes((new OutstandingCourses)->of($attempts, false)))->toBe(['GST101/2', 'CSC201/4']);
});

it('picks the latest of equal best attempts, and refuses an unknown policy', function () {
    $first = att('CSC101', 3, '4', 1);
    $second = att('CSC101', 3, '4', 2);

    expect((new RepeatAttemptSelector)->counted([$first, $second], 'highest'))->toBe([$second])
        ->and(fn () => (new RepeatAttemptSelector)->counted([$first], 'sometimes'))->toThrow(InvalidArgumentException::class);
});

it('grades a missing mark as 0 or leaves it incomplete, by the policy', function () {
    $calculator = new GradeCalculator(templateScale(UNIVERSITY));

    expect($calculator->gradeOrMissing(null, 'fail')->band->label)->toBe('F')
        ->and($calculator->gradeOrMissing(null, 'incomplete'))->toBeNull()
        ->and($calculator->gradeOrMissing('72', 'incomplete')->band->label)->toBe('A');
});

/**
 * @return array<int, PromotionRuleSnapshot>
 */
function universityRuleSnapshots(): array
{
    return array_map(fn (array $rule): PromotionRuleSnapshot => new PromotionRuleSnapshot(
        $rule['outcome'],
        $rule['level_movement'],
        $rule['sets_academic_status'],
        array_filter(['min_cgpa' => $rule['min_cgpa'] ?? null, 'previous_session_outcome' => $rule['previous_session_outcome'] ?? null]),
    ), PromotionRuleSetTemplates::all()[UNIVERSITY]['rules']);
}

function facts(?string $cgpa, ?string $previous = null, bool $final = false, array $extra = []): PromotionFacts
{
    return new PromotionFacts(
        cgpa: $cgpa === null ? null : Scaled::parse($cgpa, Scaled::POINT),
        yearRegisteredUnits: $extra['registered'] ?? 40,
        yearEarnedUnits: $extra['earned'] ?? 40,
        outstandingCourses: $extra['outstanding'] ?? 0,
        outstandingUnits: $extra['outstanding_units'] ?? 0,
        passedCodes: $extra['passed'] ?? [],
        previousOutcome: $previous,
        isFinalLevel: $final,
    );
}

it('applies the first promotion rule that holds', function (?string $cgpa, ?string $previous, bool $final, string $outcome, string $movement, ?string $status) {
    $result = (new PromotionEvaluator)->evaluate(universityRuleSnapshots(), facts($cgpa, $previous, $final));

    expect([$result->outcome, $result->movement, $result->setsAcademicStatus])->toBe([$outcome, $movement, $status]);
})->with([
    'good standing' => ['2.75', null, false, 'promote', 'next', null],
    'exactly the pass mark' => ['1.00', 'probation', false, 'promote', 'next', null],
    'below, first time' => ['0.80', null, false, 'probation', 'next', null],
    'below, already on probation' => ['0.80', 'probation', false, 'withdraw', 'none', 'withdrawn'],
    'no CGPA yet' => [null, null, false, 'probation', 'next', null],
    'final level, promoted: graduates' => ['3.10', null, true, 'promote', 'graduate', null],
    'final level, probation: stays' => ['0.70', null, true, 'probation', 'final_stay', null],
]);

it('reports what each rule required and what the student had', function () {
    $result = (new PromotionEvaluator)->evaluate(universityRuleSnapshots(), facts('0.80', 'promote'));

    expect($result->report)->toBe([
        ['rule' => 1, 'outcome' => 'promote', 'matched' => false, 'criteria' => [['criterion' => 'min_cgpa', 'required' => 'at least 1.00', 'actual' => '0.80', 'held' => false]]],
        ['rule' => 2, 'outcome' => 'withdraw', 'matched' => false, 'criteria' => [['criterion' => 'previous_session_outcome', 'required' => 'probation', 'actual' => 'promote', 'held' => false]]],
        ['rule' => 3, 'outcome' => 'probation', 'matched' => true, 'criteria' => []],
    ]);
});

it('checks every kind of condition exactly', function (string $criterion, string $value, array $extra, bool $held) {
    $rules = [new PromotionRuleSnapshot('promote', 'next', null, [$criterion => $value]), new PromotionRuleSnapshot('repeat', 'stay', null, [])];

    expect((new PromotionEvaluator)->evaluate($rules, facts('3.00', extra: $extra))->outcome)->toBe($held ? 'promote' : 'repeat');
})->with([
    'ratio exactly 75%' => ['min_earned_ratio', '75.00', ['registered' => 4, 'earned' => 3], true],
    'ratio just under' => ['min_earned_ratio', '75.01', ['registered' => 4, 'earned' => 3], false],
    'ratio with no units' => ['min_earned_ratio', '0', ['registered' => 0, 'earned' => 0], false],
    'units passed' => ['min_earned_units', '30', ['earned' => 30], true],
    'failed courses at most' => ['max_failed_courses', '2', ['outstanding' => 3], false],
    'outstanding units at most' => ['max_outstanding_units', '6', ['outstanding_units' => 6], true],
    'passed courses, any spacing' => ['must_pass_courses', 'GST 101, GST102', ['passed' => ['gst101', 'GST 102']], true],
    'a course not passed' => ['must_pass_courses', 'GST101, GST102', ['passed' => ['GST101']], false],
]);

it('gives the class a CGPA falls in, or none below every class', function (string $cgpa, ?string $class) {
    $classes = [...templateClasses(UNIVERSITY), new ClassBand('standing', 'Good standing', 0, 500)];

    expect((new ClassificationResolver)->resolve($classes, Scaled::parse($cgpa, Scaled::POINT))?->label)->toBe($class);
})->with([
    ['4.50', 'First Class'],
    ['4.49', 'Second Class Upper'],
    ['2.40', 'Second Class Lower'],
    ['1.00', 'Pass'],
    ['0.99', null],
]);

it('rounds an exact division in every mode', function () {
    expect(RoundingMode::HalfUp->divide(5, 2))->toBe(3)
        ->and(RoundingMode::HalfEven->divide(5, 2))->toBe(2)
        ->and(RoundingMode::HalfEven->divide(7, 2))->toBe(4)
        ->and(RoundingMode::Down->divide(7, 3))->toBe(2)
        ->and(RoundingMode::Up->divide(7, 3))->toBe(3)
        ->and(RoundingMode::Up->divide(6, 3))->toBe(2);
});
