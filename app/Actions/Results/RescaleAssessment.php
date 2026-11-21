<?php

namespace App\Actions\Results;

use App\Models\Assessment;
use App\Models\AssessmentResult;
use App\Models\ResultCompilation;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Changes what an assessment counts out of, so a course's assessments add up
 * to the course total, and converts the marks already recorded to the new
 * maximum (e.g. 56 out of 100 becomes 39.20 out of 70). It works on open and
 * finalized assessments, CBT ones included (their CBT then counts out of the
 * new maximum too), but not once results compiled from it are locked. Every
 * mark that changes goes into its history with the source "rescale", and the
 * reason is logged.
 */
class RescaleAssessment
{
    public const MAX = 1000;

    /**
     * @return int how many marks changed
     *
     * @throws DomainException saying what is wrong
     */
    public function handle(Assessment $assessment, string|int|float $newMaximum, string $reason, User $user): int
    {
        if (! $user->can('recordResults', [$assessment->course, $assessment->type])) {
            throw new DomainException('Only the Admin or the Exam Officer can change an assessment\'s maximum.');
        }

        if (! is_numeric($newMaximum) || (float) $newMaximum <= 0 || (float) $newMaximum > self::MAX) {
            throw new DomainException('The new maximum must be more than 0 and at most '.self::MAX.'.');
        }

        if (round((float) $newMaximum, 2) !== (float) $newMaximum) {
            throw new DomainException('The new maximum can have at most 2 decimal places.');
        }

        if (mb_strlen(trim($reason)) < 5) {
            throw new DomainException('Give a reason (at least 5 characters).');
        }

        if ($assessment->hasLockedResults()) {
            throw new DomainException(ResultCompilation::LOCKED_MESSAGE);
        }

        $old = (float) $assessment->max_score;
        $new = (float) $newMaximum;

        if ($old === $new) {
            throw new DomainException("\"{$assessment->title}\" is already out of ".number_format($new, 2).'.');
        }

        return DB::transaction(function () use ($assessment, $old, $new, $reason, $user): int {
            $changed = 0;

            foreach ($assessment->results()->whereNotNull('score')->lockForUpdate()->get() as $result) {
                /** @var AssessmentResult $result */
                $score = min($new, round((float) $result->score * $new / $old, 2));

                if ($score === (float) $result->score) {
                    continue;
                }

                $result->changes()->create([
                    'old_score' => $result->score,
                    'new_score' => $score,
                    'source' => 'rescale',
                    'changed_by' => $user->id,
                    'changed_at' => now(),
                ]);

                $result->update(['score' => $score]);
                $changed++;
            }

            $assessment->update(['max_score' => $new]);

            if ($assessment->cbtTest !== null) {
                $assessment->cbtTest->update(['max_score' => $new]);
                $assessment->cbtTest->recordEvent('rescaled', $user, $assessment->cbtTest->status, $assessment->cbtTest->status, trim($reason), ['from' => $old, 'to' => $new]);
            }

            Log::info('Assessment rescaled', [
                'school_id' => $assessment->school_id,
                'assessment_id' => $assessment->id,
                'from' => $old,
                'to' => $new,
                'marks_changed' => $changed,
                'reason' => trim($reason),
                'user_id' => $user->id,
            ]);

            return $changed;
        });
    }
}
