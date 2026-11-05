<?php

namespace App\Actions\Results\Engine;

/**
 * A CGPA range (inclusive, at Scaled::POINT) that earns a class, of one kind
 * (final or standing).
 */
final readonly class ClassBand
{
    public function __construct(
        public string $kind,
        public string $label,
        public int $minCgpa,
        public int $maxCgpa,
    ) {}
}
