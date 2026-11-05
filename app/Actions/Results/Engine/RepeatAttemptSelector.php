<?php

namespace App\Actions\Results\Engine;

use InvalidArgumentException;

/**
 * Which attempts count in the cumulative totals when a course (by its repeat
 * key) was taken more than once: the latest, the best (the latest of equal
 * best), or every one.
 */
final class RepeatAttemptSelector
{
    public const LATEST = 'latest';

    public const HIGHEST = 'highest';

    public const ALL_ATTEMPTS = 'all_attempts';

    /**
     * @param  array<int, Attempt>  $attempts
     * @return array<int, Attempt> the counted attempts, in the order given
     *
     * @throws InvalidArgumentException on an unknown policy
     */
    public function counted(array $attempts, string $policy): array
    {
        if ($policy === self::ALL_ATTEMPTS) {
            return array_values($attempts);
        }

        if (! in_array($policy, [self::LATEST, self::HIGHEST], true)) {
            throw new InvalidArgumentException("Unknown repeat policy: {$policy}.");
        }

        $chosen = [];

        foreach ($attempts as $index => $attempt) {
            $current = $chosen[$attempt->key] ?? null;

            if ($current === null || $this->replaces($attempt, $attempts[$current], $policy)) {
                $chosen[$attempt->key] = $index;
            }
        }

        return array_values(array_intersect_key($attempts, array_flip($chosen)));
    }

    /**
     * Ties on order keep the later one in the list; ties on grade point keep
     * the later attempt.
     */
    private function replaces(Attempt $candidate, Attempt $current, string $policy): bool
    {
        if ($policy === self::HIGHEST && $candidate->gradePoint !== $current->gradePoint) {
            return $candidate->gradePoint > $current->gradePoint;
        }

        return $candidate->order >= $current->order;
    }
}
