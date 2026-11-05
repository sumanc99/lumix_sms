<?php

namespace App\Actions\Results\Engine;

/**
 * How a value is rounded to fewer decimals. Works on scaled integers (e.g.
 * 39.5 at scale 2 is 3950), so no floating-point error can creep in.
 */
enum RoundingMode: string
{
    case HalfUp = 'half_up';
    case HalfEven = 'half_even';
    case Down = 'down';
    case Up = 'up';

    /**
     * @return array<string, string> value => label, for forms
     */
    public static function options(): array
    {
        return [
            self::HalfUp->value => 'Half up (39.5 → 40)',
            self::HalfEven->value => 'Half to even (39.5 → 40, 40.5 → 40)',
            self::Down->value => 'Down (39.9 → 39)',
            self::Up->value => 'Up (39.1 → 40)',
        ];
    }

    /**
     * Rounds a non-negative value held at $fromScale decimals to $toScale
     * decimals, and returns it at $toScale.
     */
    public function round(int $value, int $fromScale, int $toScale): int
    {
        if ($toScale >= $fromScale) {
            return $value * 10 ** ($toScale - $fromScale);
        }

        $factor = 10 ** ($fromScale - $toScale);
        $quotient = intdiv($value, $factor);
        $remainder = $value % $factor;

        return $quotient + match ($this) {
            self::HalfUp => 2 * $remainder >= $factor ? 1 : 0,
            self::HalfEven => (2 * $remainder > $factor || (2 * $remainder === $factor && $quotient % 2 === 1)) ? 1 : 0,
            self::Down => 0,
            self::Up => $remainder > 0 ? 1 : 0,
        };
    }

    /**
     * numerator / denominator, rounded to a whole number with this mode,
     * exactly (no floating point). Both are non-negative; denominator > 0.
     */
    public function divide(int $numerator, int $denominator): int
    {
        $quotient = intdiv($numerator, $denominator);
        $remainder = $numerator % $denominator;

        return $quotient + match ($this) {
            self::HalfUp => 2 * $remainder >= $denominator ? 1 : 0,
            self::HalfEven => (2 * $remainder > $denominator || (2 * $remainder === $denominator && $quotient % 2 === 1)) ? 1 : 0,
            self::Down => 0,
            self::Up => $remainder > 0 ? 1 : 0,
        };
    }
}
