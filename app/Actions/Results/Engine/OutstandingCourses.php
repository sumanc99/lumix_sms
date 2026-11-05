<?php

namespace App\Actions\Results\Engine;

/**
 * Courses a student failed and has not passed since (by repeat key, across
 * the whole record, opening-balance failed courses included). A failed
 * elective only counts when the policy says so. Courses never registered are
 * never outstanding.
 */
final class OutstandingCourses
{
    /**
     * @param  array<int, Attempt>  $attempts  every attempt so far, opening-balance failed courses included
     * @return array<int, Attempt> the latest attempt of each outstanding course
     */
    public function of(array $attempts, bool $failedElectivesOutstanding): array
    {
        $byKey = [];

        foreach ($attempts as $attempt) {
            $byKey[$attempt->key][] = $attempt;
        }

        $outstanding = [];

        foreach ($byKey as $tries) {
            if (array_filter($tries, fn (Attempt $attempt): bool => $attempt->isPass) !== []) {
                continue;
            }

            usort($tries, fn (Attempt $a, Attempt $b): int => $a->order <=> $b->order);
            $latest = end($tries);

            if ($latest->isElective && ! $failedElectivesOutstanding) {
                continue;
            }

            $outstanding[] = $latest;
        }

        return $outstanding;
    }
}
