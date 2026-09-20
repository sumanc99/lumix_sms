<?php

namespace App\Actions;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;

/**
 * The A4 (landscape) PDF of a CBT score sheet.
 */
class GenerateCbtScoreSheetPdf
{
    /**
     * @param  array<string, mixed>  $sheet  from BuildCbtScoreSheet
     */
    public function handle(array $sheet): DomPdf
    {
        return Pdf::loadView('pdf.cbt-score-sheet', $sheet)
            ->setPaper('a4', 'landscape')
            ->setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);
    }
}
