<?php

namespace App\Actions;

use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;

/**
 * A4 PDFs of the attendance sheet (landscape, room for many dates) and the
 * CA sheet (portrait) for the students of one course.
 */
class GenerateCourseSheetPdf
{
    /**
     * @param  array<string, mixed>  $sheet  from BuildCourseSheet
     */
    public function attendance(array $sheet, int $dates): DomPdf
    {
        return $this->render('pdf.attendance-sheet', $sheet + ['dates' => $dates], 'landscape');
    }

    /**
     * @param  array<string, mixed>  $sheet
     */
    public function ca(array $sheet, int $assessments, ?int $maxScore): DomPdf
    {
        return $this->render('pdf.ca-sheet', $sheet + ['assessments' => $assessments, 'maxScore' => $maxScore], 'portrait');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function render(string $view, array $data, string $orientation): DomPdf
    {
        return Pdf::loadView($view, $data)
            ->setPaper('a4', $orientation)
            ->setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);
    }
}
