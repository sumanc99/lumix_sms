<?php

namespace App\Actions\Results\Engine;

/**
 * One score band: scores from min to max (inclusive, after rounding) get
 * this label and grade point. Scores at Scaled::SCORE, points at Scaled::POINT.
 */
final readonly class GradeBand
{
    public function __construct(
        public string $label,
        public int $minScore,
        public int $maxScore,
        public int $gradePoint,
        public bool $isPass,
        public ?string $remark = null,
    ) {}
}
