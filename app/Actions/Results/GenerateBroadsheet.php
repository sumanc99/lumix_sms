<?php

namespace App\Actions\Results;

use App\Models\ResultCompilation;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;

/**
 * A batch's broadsheet as a PDF to print and sign (landscape, A3 when many
 * courses); and its summary sheet, the same students with only the semester
 * and cumulative figures and their carry-over courses (failed and not yet
 * passed), no course columns.
 */
class GenerateBroadsheet
{
    public function __construct(private readonly BuildBroadsheet $build) {}

    public function pdf(ResultCompilation $batch): DomPdf
    {
        $data = $this->build->handle($batch);

        return Pdf::loadView('pdf.broadsheet', $data)
            ->setPaper($data['courses']->count() > 8 ? 'a3' : 'a4', 'landscape')
            ->setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);
    }

    public function summaryPdf(ResultCompilation $batch): DomPdf
    {
        return Pdf::loadView('pdf.result-summary', $this->summaryData($batch))
            ->setPaper('a4', 'portrait')
            ->setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);
    }

    /**
     * What the summary sheet shows: the broadsheet's figures under its own title.
     *
     * @return array<string, mixed>
     */
    public function summaryData(ResultCompilation $batch): array
    {
        return ['title' => 'Semester Result Summary'] + $this->build->handle($batch);
    }
}
