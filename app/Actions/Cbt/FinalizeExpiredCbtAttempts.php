<?php

namespace App\Actions\Cbt;

use App\Models\CbtAttempt;
use Illuminate\Support\Facades\DB;

/**
 * Ends attempts whose time (plus the short sync grace for answers queued
 * while offline) has run out. It runs on a schedule, and also whenever an
 * attempt is touched, so an expired attempt is finalized even if the student
 * never comes back. The answers the server already holds are graded.
 */
class FinalizeExpiredCbtAttempts
{
    /**
     * Finalizes every attempt that is past its deadline and grace window.
     */
    public function sweep(): int
    {
        $finalized = 0;

        CbtAttempt::query()
            ->where('status', 'in_progress')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->with('cbtTest')
            ->each(function (CbtAttempt $attempt) use (&$finalized): void {
                $finalized += $this->one($attempt) ? 1 : 0;
            });

        return $finalized;
    }

    /**
     * Finalizes this attempt if it is past its deadline and grace window.
     */
    public function one(CbtAttempt $attempt): bool
    {
        return DB::transaction(function () use ($attempt): bool {
            $fresh = CbtAttempt::query()->lockForUpdate()->find($attempt->id);

            if (! $fresh || ! $fresh->isInProgress() || $fresh->expires_at === null || $fresh->withinSyncGrace() || ! $fresh->hasExpired()) {
                return false;
            }

            $fresh->recordEvent('time_expired', false, ['expires_at' => $fresh->expires_at->toIso8601String()]);
            $fresh->finalize(auto: true, reason: 'time_expired');

            $attempt->setRawAttributes($fresh->fresh()->getAttributes(), true);

            return true;
        });
    }
}
