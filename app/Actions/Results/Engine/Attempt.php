<?php

namespace App\Actions\Results\Engine;

/**
 * One go at a course, as the engine counts it: a graded Lumix registration,
 * or a failed course brought in with a student's opening balance (already
 * inside its totals). Attempts with the same key are the same course
 * (Course::repeatKey(); an unmatched opening-balance course gets a key of
 * its own). Grade points at Scaled::POINT.
 */
final readonly class Attempt
{
    public function __construct(
        public string $key,
        public string $code,
        public int $units,
        public int $gradePoint,
        public bool $isPass,
        public int $order,
        public bool $isElective = false,
        public bool $fromOpeningBalance = false,
    ) {}

    /**
     * Units × grade point, at Scaled::POINT.
     */
    public function points(): int
    {
        return $this->units * $this->gradePoint;
    }

    public static function graded(string $key, string $code, int $units, GradeResult $grade, int $order, bool $isElective = false): self
    {
        return new self($key, $code, $units, $grade->band->gradePoint, $grade->band->isPass, $order, $isElective);
    }
}
