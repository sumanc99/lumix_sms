<?php

namespace App\Actions\Results\Engine;

/**
 * Everything the engine needs from a grading scheme, frozen: no database,
 * so results can always be recomputed from the same values. Scores at
 * Scaled::SCORE, points at Scaled::POINT.
 */
final readonly class GradingScale
{
    /**
     * @param  array<int, GradeBand>  $bands  lowest scores first
     */
    public function __construct(
        public int $courseTotal,
        public int $scorePrecision,
        public RoundingMode $scoreRounding,
        public int $maxGradePoint,
        public int $resultDecimals,
        public RoundingMode $resultRounding,
        public array $bands,
    ) {}
}
