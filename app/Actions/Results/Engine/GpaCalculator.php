<?php

namespace App\Actions\Results\Engine;

/**
 * A semester's totals: every course taken that semester counts, electives
 * and repeats included (no course is left out of the GPA).
 */
final class GpaCalculator
{
    public function __construct(private readonly GradingScale $scale) {}

    /**
     * @param  array<int, Attempt>  $attempts  the semester's graded courses
     */
    public function semester(array $attempts): Totals
    {
        $registered = 0;
        $earned = 0;
        $points = 0;

        foreach ($attempts as $attempt) {
            $registered += $attempt->units;
            $earned += $attempt->isPass ? $attempt->units : 0;
            $points += $attempt->points();
        }

        return Totals::from($registered, $earned, $points, $this->scale);
    }
}
