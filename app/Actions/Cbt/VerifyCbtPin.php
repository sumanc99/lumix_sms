<?php

namespace App\Actions\Cbt;

use App\Models\CbtTest;

/**
 * The PIN gate a student must pass before StartCbtAttempt is ever called.
 * Deliberately separate from StartCbtAttempt itself: the PIN is a classroom
 * shared-secret, not an eligibility rule, and checking it here means it can
 * never substitute for - or short-circuit - the registration/eligibility
 * checks StartCbtAttempt already does on its own.
 */
class VerifyCbtPin
{
    /**
     * @throws CbtAttemptException if the PIN is missing or does not match
     */
    public function handle(CbtTest $cbt, ?string $pin): void
    {
        if (! $cbt->pinMatches($pin)) {
            throw new CbtAttemptException('invalid_pin', 'That PIN is not correct. Check with your invigilator and try again.', 422);
        }
    }
}
