<?php

namespace App\Actions\Results\Engine;

use InvalidArgumentException;

/**
 * Exact decimal numbers as integers: "39.50" at scale 4 is 395000. Inputs
 * are strings (as the database returns decimals) or integers, never floats.
 */
final class Scaled
{
    /** Decimals every course score is held at inside the engine. */
    public const SCORE = 4;

    /** Decimals grade points, GPA and CGPA are held at inside the engine. */
    public const POINT = 2;

    /**
     * @throws InvalidArgumentException when the value is not a plain non-negative number, or has more decimals than $scale
     */
    public static function parse(string|int $value, int $scale): int
    {
        $value = trim((string) $value);

        if (! preg_match('/^(\d+)(?:\.(\d*))?$/', $value, $parts)) {
            throw new InvalidArgumentException("\"{$value}\" is not a number of 0 or more.");
        }

        $fraction = rtrim($parts[2] ?? '', '0');

        if (strlen($fraction) > $scale) {
            throw new InvalidArgumentException("\"{$value}\" has more than {$scale} decimal places.");
        }

        return (int) $parts[1] * 10 ** $scale + (int) str_pad($fraction, $scale, '0');
    }

    /**
     * 10 to the power of $digits, as a whole number.
     *
     * @throws InvalidArgumentException when $digits is negative (the result would not be whole)
     */
    public static function factor(int $digits): int
    {
        if ($digits < 0) {
            throw new InvalidArgumentException('More decimals were asked for than the engine holds.');
        }

        $factor = 1;

        for ($i = 0; $i < $digits; $i++) {
            $factor *= 10;
        }

        return $factor;
    }

    /**
     * Whether $value (at $scale) has no digits beyond $decimals decimals.
     */
    public static function hasAtMostDecimals(int $value, int $scale, int $decimals): bool
    {
        return $decimals >= $scale || $value % 10 ** ($scale - $decimals) === 0;
    }

    /**
     * "39.5" for 395000 at scale 4 with 1 decimal shown; trailing zeros kept
     * up to $decimals.
     */
    public static function format(int $value, int $scale, ?int $decimals = null): string
    {
        $decimals ??= $scale;
        $value = intdiv($value, 10 ** max(0, $scale - $decimals));
        $whole = intdiv($value, 10 ** $decimals);

        return $decimals === 0 ? (string) $whole : $whole.'.'.str_pad((string) ($value % 10 ** $decimals), $decimals, '0', STR_PAD_LEFT);
    }
}
