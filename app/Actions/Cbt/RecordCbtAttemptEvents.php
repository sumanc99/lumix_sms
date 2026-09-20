<?php

namespace App\Actions\Cbt;

use App\Models\CbtAttempt;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Records what the browser reports about an attempt (tab switches, connection
 * changes) and enforces the violation policy. The violation count is worked
 * out here from the events stored, never taken from the browser: leaving the
 * page counts, rapid repeats within a few seconds count once, and when the
 * count reaches the CBT's limit the attempt is submitted automatically.
 */
class RecordCbtAttemptEvents
{
    /** Events the browser may report. */
    public const ALLOWED = ['tab_hidden', 'page_hide', 'window_blur', 'offline', 'online', 'sync_failed'];

    /** Events that count towards the violation limit. */
    public const COUNTED = ['tab_hidden', 'page_hide'];

    /** Repeats closer together than this (seconds) count as one. */
    public const DEBOUNCE_SECONDS = 3;

    public function __construct(private readonly FinalizeExpiredCbtAttempts $expiry) {}

    /**
     * @param  array<int, array{id: string, type: string, occurred_at?: string|null}>  $events
     * @return array<string, mixed>
     *
     * @throws CbtAttemptException
     */
    public function handle(CbtAttempt $attempt, ?string $token, array $events): array
    {
        $this->expiry->one($attempt);

        return DB::transaction(function () use ($attempt, $token, $events): array {
            $fresh = CbtAttempt::query()->lockForUpdate()->with('cbtTest')->findOrFail($attempt->id);
            CbtAttemptGuard::check($fresh, $token);

            $seen = $fresh->events()->whereIn('client_event_id', collect($events)->pluck('id'))->pluck('client_event_id')->flip();
            $limit = $fresh->cbtTest->effectiveViolationLimit();
            $newViolations = 0;

            foreach ($events as $event) {
                if ($seen->has($event['id']) || ! in_array($event['type'], self::ALLOWED, true)) {
                    continue;
                }

                $seen->put($event['id'], true);
                $occurredAt = $this->clamp($event['occurred_at'] ?? null, $fresh);
                $counted = in_array($event['type'], self::COUNTED, true) && ! $this->isRepeat($fresh, $occurredAt);

                $fresh->recordEvent($event['type'], $counted, [], $occurredAt, $event['id']);

                if ($counted) {
                    $fresh->violation_count++;
                    $newViolations++;
                    $fresh->save();

                    if ($fresh->violation_count >= $limit) {
                        break;
                    }
                }
            }

            $outcome = 'ok';

            if ($fresh->violation_count >= $limit && $fresh->isInProgress()) {
                $fresh->recordEvent('auto_submitted', false, ['violations' => $fresh->violation_count, 'limit' => $limit]);
                $fresh->finalize(auto: true, reason: 'violation');
                $outcome = 'submitted';
            } elseif ($newViolations > 0) {
                $fresh->recordEvent('warning_issued', false, ['violations' => $fresh->violation_count, 'limit' => $limit]);
                $outcome = 'warning';
            }

            return ['outcome' => $outcome] + AttemptState::for($fresh->fresh());
        });
    }

    /**
     * The browser's timestamp, kept inside the attempt so a forged one cannot
     * place an event in the future or before the attempt began.
     */
    private function clamp(?string $reported, CbtAttempt $attempt): CarbonInterface
    {
        $now = now();

        if ($reported === null) {
            return $now;
        }

        try {
            $time = Carbon::parse($reported);
        } catch (\Throwable) {
            return $now;
        }

        return $time->lessThan($attempt->started_at) ? $attempt->started_at->copy() : ($time->greaterThan($now) ? $now : $time);
    }

    private function isRepeat(CbtAttempt $attempt, CarbonInterface $at): bool
    {
        $last = $attempt->events()->reorder()->where('counted', true)->latest('id')->first();

        return $last !== null && abs($at->diffInSeconds($last->occurred_at ?? $last->received_at)) < self::DEBOUNCE_SECONDS;
    }
}
