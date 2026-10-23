<?php

namespace App\Actions\Cbt;

use App\Models\CbtAccessCode;
use App\Models\CbtAttempt;
use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Closes a CBT and takes it the rest of the way: deletes the CBT's temporary
 * questions, options, attempts, answers and activity log. Score finalization
 * (CbtTest::close()) and cleanup are deliberately separate steps even though
 * they run back to back: a finalize that already committed is never undone
 * by a cleanup failure, so a cleanup problem always leaves the CBT in a
 * recoverable "closed, cleanup pending" state rather than losing anything -
 * calling handle() again on such a CBT just retries the delete.
 *
 * No report of the deleted data is kept anywhere - once cleanup runs, the
 * only thing that survives is the permanent AssessmentResult score; the
 * questions, options and every student's own answers are gone for good.
 */
class CloseCbtSession
{
    public function handle(CbtTest $cbt, User $by): void
    {
        if ($cbt->status === CbtTest::LIVE) {
            $cbt->close($by);
        } elseif ($cbt->status !== CbtTest::CLOSED) {
            throw new DomainException('Only a live CBT can be closed.');
        }

        $cbt->refresh();

        if ($cbt->isDataPurged()) {
            return; // already fully cleaned up - nothing left to do
        }

        $this->deleteTemporaryData($cbt, $by);
    }

    private function deleteTemporaryData(CbtTest $cbt, User $by): void
    {
        try {
            DB::transaction(function () use ($cbt): void {
                // deleting attempts cascades their answers and activity log;
                // deleting questions cascades their options (and any
                // remaining answers) - see the cbt_* migrations' FK actions
                CbtAttempt::where('cbt_test_id', $cbt->id)->delete();
                CbtQuestion::where('cbt_test_id', $cbt->id)->delete();
                // access codes are not reached by either of the cascades above -
                // they are keyed by (cbt_test_id, student_id), not by attempt or question
                CbtAccessCode::where('cbt_test_id', $cbt->id)->delete();
            });
        } catch (Throwable $exception) {
            $cbt->recordEvent('cleanup_failed', $by, null, null, $exception->getMessage());
            Log::error('CBT temporary data cleanup failed', ['cbt_test_id' => $cbt->id, 'exception' => $exception]);

            throw new DomainException('The CBT is closed and its results are safely finalized, but deleting the temporary data failed. The finalized results are unaffected - try closing it again.');
        }

        $cbt->update(['data_purged_at' => now()]);
        $cbt->recordEvent('data_purged', $by);
    }
}
