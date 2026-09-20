<?php

namespace App\Actions\Cbt;

use App\Models\CbtAnswer;
use App\Models\CbtAttempt;
use Illuminate\Support\Facades\DB;

/**
 * Finalizes a student's attempt. Before it does, the browser says which
 * answer revisions it believes are saved (a manifest) and the server checks
 * it holds at least those: if anything is missing the submit is refused and
 * the missing questions are named, so the browser can resend them. This is how
 * "everything is synchronised" is confirmed rather than assumed. Grading and
 * the official result use the existing finalize logic; submitting twice is
 * harmless and returns the same outcome.
 */
class SubmitCbtAttempt
{
    public function __construct(private readonly FinalizeExpiredCbtAttempts $expiry) {}

    /**
     * @param  array<int|string, int>  $manifest  question id => the revision the browser has saved
     * @return array<string, mixed>
     *
     * @throws CbtAttemptException
     */
    public function handle(CbtAttempt $attempt, ?string $token, array $manifest): array
    {
        $this->expiry->one($attempt);

        return DB::transaction(function () use ($attempt, $token, $manifest): array {
            $fresh = CbtAttempt::query()->lockForUpdate()->with('cbtTest')->findOrFail($attempt->id);

            // already done (a repeat, or ended by the timer or the CBT closing): report how it ended
            if (! $fresh->isInProgress()) {
                return $this->outcome($fresh);
            }

            $window = CbtAttemptGuard::check($fresh, $token);
            $missing = $this->missing($fresh, $manifest);

            // the deadline wins over sync: after time is up, whatever the server holds is what counts
            if ($missing !== [] && $window === CbtAttemptGuard::OPEN) {
                throw new CbtAttemptException('sync_mismatch', 'Some answers have not reached the server yet.', 409, ['missing' => $missing]);
            }

            $expired = $window === CbtAttemptGuard::GRACE;

            $fresh->recordEvent($expired ? 'time_expired' : 'submitted', false, $missing !== [] ? ['unsynced_questions' => $missing] : []);
            $fresh->finalize(auto: $expired, reason: $expired ? 'time_expired' : 'student');

            return $this->outcome($fresh->fresh());
        });
    }

    /**
     * @param  array<int|string, int>  $manifest
     * @return array<int, int>
     */
    private function missing(CbtAttempt $attempt, array $manifest): array
    {
        $held = CbtAnswer::query()->where('cbt_attempt_id', $attempt->id)->pluck('revision', 'cbt_question_id');

        return collect($manifest)
            ->filter(fn ($revision, $questionId): bool => (int) ($held[$questionId] ?? 0) < (int) $revision)
            ->keys()
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function outcome(CbtAttempt $attempt): array
    {
        $total = $attempt->cbtTest->questions()->count();
        $answered = $attempt->answers()->whereNotNull('cbt_option_id')->count();

        return AttemptState::for($attempt) + ['answered' => $answered, 'total' => $total];
    }
}
