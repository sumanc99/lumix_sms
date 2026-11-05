<?php

namespace App\Actions\Results;

use App\Models\ResultCompilation;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * A batch's broadsheet, as a PDF to print and sign (landscape, A3 when many
 * courses) or an Excel file to work with (the broadsheet, and every course
 * result one per row).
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

    /**
     * @return string path of a temporary .xlsx file the caller must delete
     */
    public function xlsx(ResultCompilation $batch): string
    {
        $data = $this->build->handle($batch);
        $path = tempnam(sys_get_temp_dir(), 'broadsheet').'.xlsx';
        $bold = (new Style)->setFontBold();
        $heading = (new Style)->setFontBold()->setBackgroundColor('E8E8E8');

        $options = new Options;
        $options->setColumnWidth(18, 1);
        $options->setColumnWidth(30, 2);
        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Broadsheet');

        $writer->addRow(Row::fromValues([$data['schoolName']], $bold));
        $writer->addRow(Row::fromValues([$data['title'].': '.$data['department'].', '.$data['level'].', '.$data['session']]));
        $writer->addRow(Row::fromValues(['Status: '.$data['status'].($data['isFinal'] ? '' : ' (provisional)').' · '.$data['policy']]));
        $writer->addRow(Row::fromValues([]));

        $courseHeadings = $data['courses']->flatMap(fn (array $course): array => ["{$course['code']} score", "{$course['code']} grade"])->all();
        $writer->addRow(Row::fromValues(['Matric Number', 'Name', ...$courseHeadings, 'TCR', 'TCE', 'TCF', 'TGP', 'GPA', 'CTCR', 'CTCE', 'CTGP', 'CGPA', 'Standing', 'Outstanding', 'Restated'], $heading));

        foreach ($data['rows'] as $row) {
            $cells = [$row['matric'], $row['name']];

            foreach ($data['courses'] as $course) {
                $grade = $row['grades'][$course['code']] ?? null;
                array_push($cells, $grade === null ? '' : (float) $grade['score'], $grade === null ? '' : $grade['grade'].($grade['carryover'] ? '*' : ''));
            }

            $writer->addRow(Row::fromValues([
                ...$cells,
                $row['tcr'], $row['tce'], $row['tcf'], (float) $row['tgp'], $row['gpa'] === null ? '' : (float) $row['gpa'],
                $row['ctcr'], $row['ctce'], (float) $row['ctgp'], $row['cgpa'] === null ? '' : (float) $row['cgpa'],
                $row['standing'] ?? '', implode(', ', $row['outstanding']), $row['restated'] ? 'Yes' : '',
            ]));
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('Courses');
        $writer->addRow(Row::fromValues(['Matric Number', 'Name', 'Course Code', 'Course Title', 'Units', 'Score', 'Grade', 'Pass', 'Carryover'], $heading));

        foreach ($data['rows'] as $row) {
            foreach ($row['grades'] as $code => $grade) {
                $course = $data['courses']->firstWhere('code', $code);
                $writer->addRow(Row::fromValues([$row['matric'], $row['name'], $code, $course['title'], $course['units'], (float) $grade['score'], $grade['grade'], $grade['pass'] ? 'Yes' : 'No', $grade['carryover'] ? 'Yes' : '']));
            }
        }

        $writer->close();

        return $path;
    }
}
