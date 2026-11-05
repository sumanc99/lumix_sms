<?php

namespace App\Actions\Results\Engine;

/**
 * Units and grade points for a semester or a whole record, and the average
 * they give. Grade points at Scaled::POINT; gpa at Scaled::POINT after
 * rounding to the scheme's result decimals, or null when no units count.
 */
final readonly class Totals
{
    public function __construct(
        public int $registeredUnits,
        public int $earnedUnits,
        public int $gradePoints,
        public ?int $gpa,
    ) {}

    public function failedUnits(): int
    {
        return $this->registeredUnits - $this->earnedUnits;
    }

    /**
     * The average of $gradePoints over $registeredUnits, rounded to the
     * scheme's result decimals with its mode. Exact: the division itself is
     * rounded, so 97 points over 40 units is 2.425, which half-up makes 2.43
     * and half-to-even 2.42.
     */
    public static function from(int $registeredUnits, int $earnedUnits, int $gradePoints, GradingScale $scale): self
    {
        $gpa = null;

        if ($registeredUnits > 0) {
            $rounded = $scale->resultRounding->divide($gradePoints * Scaled::factor($scale->resultDecimals), $registeredUnits * Scaled::factor(Scaled::POINT));
            $gpa = $rounded * Scaled::factor(Scaled::POINT - $scale->resultDecimals);
        }

        return new self($registeredUnits, $earnedUnits, $gradePoints, $gpa);
    }
}
