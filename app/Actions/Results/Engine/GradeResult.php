<?php

namespace App\Actions\Results\Engine;

/**
 * A course score as graded: the score after rounding (at Scaled::SCORE) and
 * the band it fell in.
 */
final readonly class GradeResult
{
    public function __construct(
        public int $roundedScore,
        public GradeBand $band,
    ) {}
}
