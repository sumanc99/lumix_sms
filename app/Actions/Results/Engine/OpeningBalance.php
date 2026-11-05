<?php

namespace App\Actions\Results\Engine;

/**
 * What a student brought from before Lumix: cumulative units registered and
 * earned, cumulative grade points (Scaled::POINT), and the failed courses not
 * yet passed, which are already inside those totals.
 */
final readonly class OpeningBalance
{
    /**
     * @param  array<int, Attempt>  $failedCourses  with fromOpeningBalance set and order 0
     */
    public function __construct(
        public int $registeredUnits,
        public int $earnedUnits,
        public int $gradePoints,
        public array $failedCourses = [],
    ) {}
}
