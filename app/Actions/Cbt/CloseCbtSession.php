<?php

namespace App\Actions\Cbt;

use App\Actions\BuildCbtExamReport;
use App\Actions\GenerateCbtExamReportPdf;
use App\Models\CbtAttempt;
use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Closes a CBT and takes it the rest of the way: generates and verifies the
 * permanent exam report, then deletes the CBT's temporary questions,
 * options, attempts, answers and activity log - only once the report is
 * confirmed safely on disk. Score finalization (CbtTest::close()) and
 * cleanup are deliberately separate steps even though they run back to
 * back: a finalize that already committed is never undone by a cleanup
 * failure, so a report-generation problem always leaves the CBT in a
 * recoverable "closed, cleanup pending" state rather than losing anything.
 *
 * Also the entry point for retrying just the report+cleanup half, when a
 * CBT is already closed but its temporary data has not been deleted yet
 * (report_path is still null) - calling handle() again on such a CBT skips
 * straight to the report step, since finalization already happened.
 */
class CloseCbtSession
{
    private const DISK = 'local';

    private const REPORT_DIRECTORY = 'cbt-reports';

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

        $this->generateAndVerifyReport($cbt, $by);
        $this->deleteTemporaryData($cbt, $by);
    }

    private function generateAndVerifyReport(CbtTest $cbt, User $by): void
    {
        if ($cbt->report_path !== null) {
            return; // a previous attempt already generated and saved it
        }

        try {
            $report = app(BuildCbtExamReport::class)->handle($cbt);
            $pdf = app(GenerateCbtExamReportPdf::class)->handle($report);
            $path = self::REPORT_DIRECTORY.'/'.$cbt->id.'-'.Str::random(8).'.pdf';

            Storage::disk(self::DISK)->put($path, $pdf->output());

            if (! Storage::disk(self::DISK)->exists($path) || Storage::disk(self::DISK)->size($path) === 0) {
                throw new DomainException('The generated report file is missing or empty.');
            }
        } catch (Throwable $exception) {
            $cbt->recordEvent('report_generation_failed', $by, null, null, $exception->getMessage());
            Log::error('CBT exam report generation failed', ['cbt_test_id' => $cbt->id, 'exception' => $exception]);

            throw new DomainException('The CBT is closed and its results are safely finalized, but the exam report could not be generated ('.$exception->getMessage().'). Nothing was deleted - try closing it again.');
        }

        $cbt->update(['report_path' => $path, 'report_generated_at' => now()]);
        $cbt->recordEvent('report_generated', $by, null, null, null, ['path' => $path]);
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
            });
        } catch (Throwable $exception) {
            $cbt->recordEvent('cleanup_failed', $by, null, null, $exception->getMessage());
            Log::error('CBT temporary data cleanup failed', ['cbt_test_id' => $cbt->id, 'exception' => $exception]);

            throw new DomainException('The CBT is closed and its exam report was saved, but deleting the temporary data failed. The finalized results are unaffected - try closing it again.');
        }

        $cbt->update(['data_purged_at' => now()]);
        $cbt->recordEvent('data_purged', $by);
    }
}
