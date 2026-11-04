<?php

use App\Actions\Results\Engine\GradeBand;
use App\Actions\Results\Engine\GradeCalculator;
use App\Actions\Results\Engine\GradingScale;
use App\Actions\Results\Engine\RoundingMode;
use App\Actions\Results\Engine\Scaled;

/**
 * F 0-39 (fail), E 40-44, A 45-100, whole-number scores.
 */
function calculator(RoundingMode $mode, int $precision = 0): GradeCalculator
{
    $score = fn (string $value): int => Scaled::parse($value, Scaled::SCORE);

    return new GradeCalculator(new GradingScale(
        courseTotal: $score('100'),
        scorePrecision: $precision,
        scoreRounding: $mode,
        maxGradePoint: 500,
        resultDecimals: 2,
        resultRounding: RoundingMode::HalfUp,
        bands: $precision === 0
            ? [new GradeBand('F', $score('0'), $score('39'), 0, false), new GradeBand('E', $score('40'), $score('44'), 100, true), new GradeBand('A', $score('45'), $score('100'), 500, true)]
            : [new GradeBand('F', $score('0'), $score('39.9'), 0, false), new GradeBand('E', $score('40'), $score('44.9'), 100, true), new GradeBand('A', $score('45'), $score('100'), 500, true)],
    ));
}

it('rounds the score with the scheme\'s mode before banding, at the pass mark', function (RoundingMode $mode, string $score, string $grade) {
    expect(calculator($mode)->grade($score)->band->label)->toBe($grade);
})->with([
    'half up 39.4' => [RoundingMode::HalfUp, '39.4', 'F'],
    'half up 39.5' => [RoundingMode::HalfUp, '39.5', 'E'],
    'half up 40' => [RoundingMode::HalfUp, '40', 'E'],
    'half even 39.5' => [RoundingMode::HalfEven, '39.5', 'E'],
    'half even 40.5' => [RoundingMode::HalfEven, '40.5', 'E'],
    'half even 39.4' => [RoundingMode::HalfEven, '39.4', 'F'],
    'down 39.9' => [RoundingMode::Down, '39.9', 'F'],
    'down 40' => [RoundingMode::Down, '40', 'E'],
    'up 39.1' => [RoundingMode::Up, '39.1', 'E'],
    'up 39' => [RoundingMode::Up, '39', 'F'],
    'top of the scale' => [RoundingMode::HalfUp, '100', 'A'],
    'bottom of the scale' => [RoundingMode::HalfUp, '0', 'F'],
]);

it('keeps the rounded score, at one decimal when the scheme says so', function () {
    expect(Scaled::format(calculator(RoundingMode::HalfUp)->grade('39.50')->roundedScore, Scaled::SCORE, 0))->toBe('40')
        ->and(calculator(RoundingMode::HalfUp, precision: 1)->grade('39.94')->band->label)->toBe('F')
        ->and(calculator(RoundingMode::HalfUp, precision: 1)->grade('39.95')->band->label)->toBe('E');
});

it('refuses a score above the course total or one that is not a number', function (string $score) {
    expect(fn () => calculator(RoundingMode::HalfUp)->grade($score))->toThrow(InvalidArgumentException::class);
})->with(['100.5', '-1', 'abc', '']);

it('rounds scaled integers exactly in every mode', function (RoundingMode $mode, int $value, int $expected) {
    // 2.425 at 3 decimals, to 2 decimals
    expect($mode->round($value, 3, 2))->toBe($expected);
})->with([
    'half up 2.425' => [RoundingMode::HalfUp, 2425, 243],
    'half even 2.425' => [RoundingMode::HalfEven, 2425, 242],
    'half even 2.435' => [RoundingMode::HalfEven, 2435, 244],
    'down 2.429' => [RoundingMode::Down, 2429, 242],
    'up 2.421' => [RoundingMode::Up, 2421, 243],
]);

it('parses decimals exactly and refuses more decimals than it holds', function () {
    expect(Scaled::parse('39.50', 4))->toBe(395000)
        ->and(Scaled::parse('70', 2))->toBe(7000)
        ->and(Scaled::parse('1.230', 2))->toBe(123)
        ->and(Scaled::format(395000, 4, 1))->toBe('39.5')
        ->and(fn () => Scaled::parse('1.234', 2))->toThrow(InvalidArgumentException::class);
});
