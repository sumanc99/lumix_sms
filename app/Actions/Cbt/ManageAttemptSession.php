<?php

namespace App\Actions\Cbt;

use App\Models\CbtAttempt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Keeps an attempt to one browser window at a time. The attempt holds a random
 * session token that only the window it was given to knows; every save,
 * heartbeat and submission must carry it, so a second window without it is
 * refused by the server (a client-side hint alone would not be enough).
 *
 *  - A window is given the token when the attempt has no live session: it was
 *    never opened, was released on leaving, or the last window went quiet
 *    (no heartbeat) for STALE_AFTER_SECONDS.
 *  - Otherwise the newcomer is refused with "session_taken" and may take the
 *    attempt over on purpose, at most MAX_TAKEOVERS times (each is logged).
 *    After that an Exam Officer has to reset it.
 */
class ManageAttemptSession
{
    public const STALE_AFTER_SECONDS = 45;

    public const MAX_TAKEOVERS = 3;

    /**
     * Gives this window the attempt's session token, unless another window is live.
     */
    public function open(CbtAttempt $attempt): string
    {
        return DB::transaction(function () use ($attempt): string {
            $fresh = CbtAttempt::query()->lockForUpdate()->findOrFail($attempt->id);

            if ($fresh->session_token !== null && $this->isLive($fresh)) {
                throw new CbtAttemptException('session_taken', 'This CBT is already open in another window or device.', 409, [
                    'can_take_over' => $fresh->claim_count < self::MAX_TAKEOVERS,
                ]);
            }

            return $this->issue($fresh, forced: false);
        });
    }

    /**
     * Takes the attempt over from another window, on purpose. Logged and limited.
     */
    public function claim(CbtAttempt $attempt): string
    {
        return DB::transaction(function () use ($attempt): string {
            $fresh = CbtAttempt::query()->lockForUpdate()->findOrFail($attempt->id);

            if (! $fresh->isInProgress()) {
                throw new CbtAttemptException('not_in_progress', 'This attempt has ended.', 409);
            }

            if ($fresh->session_token !== null && $this->isLive($fresh)) {
                if ($fresh->claim_count >= self::MAX_TAKEOVERS) {
                    throw new CbtAttemptException('takeover_limit', 'This attempt has been moved between windows too many times. Please ask the Exam Officer for help.', 403);
                }

                $fresh->claim_count++;
                $fresh->recordEvent('session_claimed', false, ['takeovers' => $fresh->claim_count]);
            }

            return $this->issue($fresh, forced: true);
        });
    }

    /**
     * The window says it is still here. Refused (so the screen locks) if it is
     * no longer the attempt's window; otherwise returns the server's view of time.
     *
     * @return array<string, mixed>
     */
    public function heartbeat(CbtAttempt $attempt, ?string $token): array
    {
        if ($attempt->isInProgress()) {
            CbtAttemptGuard::check($attempt, $token);
            $attempt->update(['last_heartbeat_at' => now()]);
        }

        return AttemptState::for($attempt->fresh());
    }

    /**
     * The window gives the attempt up (page closed or refreshed) so the next
     * window can continue at once instead of waiting for it to go stale.
     */
    public function release(CbtAttempt $attempt, ?string $token): void
    {
        if ($token !== null && $attempt->session_token !== null && hash_equals($attempt->session_token, $token)) {
            $attempt->update(['session_token' => null, 'last_heartbeat_at' => null]);
        }
    }

    /**
     * An Exam Officer clears the session and the takeover count.
     */
    public function reset(CbtAttempt $attempt): void
    {
        $attempt->update(['session_token' => null, 'last_heartbeat_at' => null, 'claim_count' => 0]);
        $attempt->recordEvent('session_reset');
    }

    protected function isLive(CbtAttempt $attempt): bool
    {
        return $attempt->last_heartbeat_at !== null
            && $attempt->last_heartbeat_at->greaterThan(now()->subSeconds(self::STALE_AFTER_SECONDS));
    }

    protected function issue(CbtAttempt $attempt, bool $forced): string
    {
        $token = Str::random(64);
        $resumed = $attempt->session_claimed_at !== null;

        $attempt->update(['session_token' => $token, 'session_claimed_at' => now(), 'last_heartbeat_at' => now()]);

        if ($resumed && ! $forced) {
            $attempt->recordEvent('resumed');
        }

        return $token;
    }
}
