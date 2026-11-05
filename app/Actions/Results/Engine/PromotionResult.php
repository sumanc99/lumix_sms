<?php

namespace App\Actions\Results\Engine;

/**
 * The outcome promotion rules give a student, why, and what happens to them.
 * movement is what actually happens: next (moves up), stay, none (leaves),
 * graduate (Promote on the final level), or final_stay (any other "next"
 * outcome on the final level: stays there another year).
 * report: for each rule tried, in order, each criterion with what was
 * required, what the student had, and whether it held.
 */
final readonly class PromotionResult
{
    /**
     * @param  array<int, array{rule: int, outcome: string, matched: bool, criteria: array<int, array{criterion: string, required: string, actual: string, held: bool}>}>  $report
     */
    public function __construct(
        public int $ruleIndex,
        public string $outcome,
        public string $movement,
        public ?string $setsAcademicStatus,
        public array $report,
    ) {}

    public function graduates(): bool
    {
        return $this->movement === 'graduate';
    }
}
