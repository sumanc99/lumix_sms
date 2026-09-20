<?php

namespace App\Actions\Cbt;

use App\Models\CbtAttempt;

/**
 * The checks every write to an attempt goes through: it must be in progress,
 * the caller must hold its session token, and it must be within its time.
 * Time is the server's: after the deadline only a short sync grace remains
 * (for answers queued while offline), and after that nothing is accepted.
 */
class CbtAttemptGuard
{
    public const OPEN = 'open';

    public const GRACE = 'grace';

    /**
     * @return self::OPEN|self::GRACE which window the attempt is in
     *
     * @throws CbtAttemptException
     */
    public static function check(CbtAttempt $attempt, ?string $token): string
    {
        if (! $attempt->isInProgress()) {
            if ($attempt->finalized_reason === 'time_expired') {
                throw new CbtAttemptException('attempt_expired', 'Your time is up.', 409, AttemptState::for($attempt));
            }

            throw new CbtAttemptException('not_in_progress', 'This CBT has already been submitted.', 409, ['status' => $attempt->status]);
        }

        if ($attempt->session_token === null || $token === null || ! hash_equals($attempt->session_token, $token)) {
            throw new CbtAttemptException('session_taken', 'This CBT is open in another window, or this window has lost its session.', 409, [
                'can_take_over' => $attempt->claim_count < ManageAttemptSession::MAX_TAKEOVERS,
            ]);
        }

        if (! $attempt->hasExpired()) {
            return self::OPEN;
        }

        if ($attempt->withinSyncGrace()) {
            return self::GRACE;
        }

        throw new CbtAttemptException('attempt_expired', 'Your time is up.', 409, AttemptState::for($attempt));
    }
}
