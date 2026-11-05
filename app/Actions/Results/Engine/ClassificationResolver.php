<?php

namespace App\Actions\Results\Engine;

/**
 * The class a CGPA earns: the band of that kind whose range holds it, or
 * null when it is below every band (no class).
 */
final class ClassificationResolver
{
    /**
     * @param  array<int, ClassBand>  $classes
     * @param  int  $cgpa  at Scaled::POINT, already rounded
     */
    public function resolve(array $classes, int $cgpa, string $kind = 'final'): ?ClassBand
    {
        foreach ($classes as $class) {
            if ($class->kind === $kind && $cgpa >= $class->minCgpa && $cgpa <= $class->maxCgpa) {
                return $class;
            }
        }

        return null;
    }
}
