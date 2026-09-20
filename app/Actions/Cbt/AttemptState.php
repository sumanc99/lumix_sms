<?php

namespace App\Actions\Cbt;

use App\Models\CbtAttempt;

/**
 * What the browser is told about an attempt on every response. Time is
 * always the server's: the browser only counts down from these numbers.
 */
class AttemptState
{
    /**
     * @return array<string, mixed>
     */
    public static function for(CbtAttempt $attempt): array
    {
        $attempt->loadMissing('cbtTest');
        $now = now();

        return [
            'status' => $attempt->status,
            'finalized_reason' => $attempt->finalized_reason,
            'server_now' => $now->toIso8601String(),
            'expires_at' => $attempt->expires_at?->toIso8601String(),
            'seconds_remaining' => $attempt->isInProgress() ? $attempt->secondsRemaining($now) : 0,
            'sync_grace_seconds' => $attempt->cbtTest->sync_grace_seconds,
            'violations' => $attempt->violation_count,
            'violation_limit' => $attempt->cbtTest->effectiveViolationLimit(),
            'cbt_status' => $attempt->cbtTest->status,
        ];
    }
}
