<?php

namespace App\Actions\Results\Engine;

/**
 * Cumulative totals and CGPA from running totals (never an average of
 * GPAs): the opening balance, plus the Lumix attempts that count under the
 * repeat policy. An opening-balance failed course that a later attempt
 * replaces is taken back out of the opening totals. Pass the attempts up to
 * the semester being worked out, so earlier semesters' figures never change
 * because of a later retake.
 */
final class CumulativeCalculator
{
    public function __construct(
        private readonly GradingScale $scale,
        private readonly RepeatAttemptSelector $selector = new RepeatAttemptSelector,
    ) {}

    /**
     * @param  array<int, Attempt>  $attempts  Lumix attempts, oldest first
     */
    public function totals(?OpeningBalance $opening, array $attempts, string $repeatPolicy): Totals
    {
        $opening ??= new OpeningBalance(0, 0, 0);
        $counted = $this->selector->counted([...$opening->failedCourses, ...$attempts], $repeatPolicy);

        $registered = $opening->registeredUnits;
        $earned = $opening->earnedUnits;
        $points = $opening->gradePoints;

        // opening failed courses no longer counted come back out of the opening totals
        foreach ($opening->failedCourses as $failed) {
            if (! in_array($failed, $counted, true)) {
                $registered -= $failed->units;
                $earned -= $failed->isPass ? $failed->units : 0;
                $points -= $failed->points();
            }
        }

        foreach ($counted as $attempt) {
            if ($attempt->fromOpeningBalance) {
                continue;
            }

            $registered += $attempt->units;
            $earned += $attempt->isPass ? $attempt->units : 0;
            $points += $attempt->points();
        }

        return Totals::from($registered, $earned, $points, $this->scale);
    }
}
