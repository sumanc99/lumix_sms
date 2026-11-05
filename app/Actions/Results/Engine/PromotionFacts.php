<?php

namespace App\Actions\Results\Engine;

/**
 * What a student's promotion is decided on, worked out by the caller:
 *  - cgpa: cumulative, at Scaled::POINT (null when there is none);
 *  - yearRegisteredUnits / yearEarnedUnits: units taken / passed in the
 *    academic year being decided ("units passed at least", "% of units
 *    passed");
 *  - outstandingCourses / outstandingUnits: from OutstandingCourses, across
 *    the whole record ("failed courses at most", "outstanding units at most");
 *  - passedCodes: codes of every course passed so far, any spacing or case
 *    ("has passed these courses");
 *  - previousOutcome: last academic year's outcome, null if none recorded;
 *  - isFinalLevel: whether the student is on the final level of their path.
 */
final readonly class PromotionFacts
{
    /**
     * @param  array<int, string>  $passedCodes
     */
    public function __construct(
        public ?int $cgpa,
        public int $yearRegisteredUnits,
        public int $yearEarnedUnits,
        public int $outstandingCourses,
        public int $outstandingUnits,
        public array $passedCodes,
        public ?string $previousOutcome,
        public bool $isFinalLevel,
    ) {}
}
