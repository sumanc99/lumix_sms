<?php

namespace App\Actions\Results\Engine;

use DomainException;
use InvalidArgumentException;

/**
 * Turns a course total into a grade: the score is rounded to the scheme's
 * precision with its rounding mode first, then matched to a band. So with
 * whole-number half-up rounding, 39.4 is 39 (a fail) and 39.5 is 40.
 */
final class GradeCalculator
{
    public function __construct(private readonly GradingScale $scale) {}

    /**
     * @param  string|int  $score  the course total, e.g. "39.50"
     *
     * @throws InvalidArgumentException when the score is not between 0 and the course total
     */
    public function grade(string|int $score): GradeResult
    {
        $value = Scaled::parse($score, Scaled::SCORE);

        if ($value > $this->scale->courseTotal) {
            throw new InvalidArgumentException('A score can\'t be more than the course total of '.Scaled::format($this->scale->courseTotal, Scaled::SCORE, 2).'.');
        }

        $rounded = $this->scale->scoreRounding->round($value, Scaled::SCORE, $this->scale->scorePrecision)
            * 10 ** (Scaled::SCORE - $this->scale->scorePrecision);

        foreach ($this->scale->bands as $band) {
            if ($rounded >= $band->minScore && $rounded <= $band->maxScore) {
                return new GradeResult($rounded, $band);
            }
        }

        // a validated scheme covers every score, so this means it was never checked
        throw new DomainException('No grade band covers a score of '.Scaled::format($rounded, Scaled::SCORE, $this->scale->scorePrecision).'.');
    }

    /**
     * A course total that may be missing: with the "fail" policy a missing
     * mark is graded as 0; with "incomplete" there is no grade (null) and the
     * result stays incomplete until the mark is entered.
     */
    public function gradeOrMissing(string|int|null $score, string $missingScorePolicy): ?GradeResult
    {
        if ($score !== null && $score !== '') {
            return $this->grade($score);
        }

        return $missingScorePolicy === 'fail' ? $this->grade(0) : null;
    }
}
