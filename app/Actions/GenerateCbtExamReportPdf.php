<?php

namespace App\Actions;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;

/**
 * The permanent exam report: every question, every option, and every
 * student's own answers and score - built from BuildCbtExamReport. This is
 * generated and saved to disk once, right before the CBT's temporary data
 * is deleted; it is the only record of question-level detail that survives.
 */
class GenerateCbtExamReportPdf
{
    /**
     * @param  array<string, mixed>  $report  from BuildCbtExamReport
     */
    public function handle(array $report): DomPdf
    {
        return Pdf::loadView('pdf.cbt-exam-report', $report)
            ->setPaper('a4')
            ->setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);
    }
}
