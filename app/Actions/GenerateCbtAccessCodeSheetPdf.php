<?php

namespace App\Actions;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;

/**
 * The printable sheet of access codes an Exam Officer hands out in the hall:
 * one row per student, each with their own one-time code.
 */
class GenerateCbtAccessCodeSheetPdf
{
    /**
     * @param  array<string, mixed>  $sheet  from IssueCbtAccessCodes
     */
    public function handle(array $sheet): DomPdf
    {
        return Pdf::loadView('pdf.cbt-access-code-sheet', $sheet)
            ->setPaper('a4', 'portrait')
            ->setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);
    }
}
