<?php

namespace App\Actions\Results;

use App\Models\Department;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * A year's promotion list and its failed and outstanding courses list, as a
 * PDF to print and sign or an Excel file to work with.
 */
class GeneratePromotionReports
{
    public const PROMOTION_LIST = 'promotion-list';

    public const OUTSTANDING = 'outstanding-courses';

    public const REPORTS = [
        self::PROMOTION_LIST => 'Promotion list',
        self::OUTSTANDING => 'Failed and outstanding courses',
    ];

    public function __construct(private readonly BuildPromotionReports $build) {}

    public function pdf(string $report, Department $department, string $levelCode, string $academicYear): DomPdf
    {
        $data = $report === self::PROMOTION_LIST
            ? $this->build->promotionList($department, $levelCode, $academicYear)
            : $this->build->outstandingList($department, $levelCode, $academicYear);

        return Pdf::loadView("pdf.{$report}", $data)
            ->setPaper('a4', $report === self::PROMOTION_LIST ? 'landscape' : 'portrait')
            ->setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);
    }

    /**
     * @return string path of a temporary .xlsx file the caller must delete
     */
    public function xlsx(string $report, Department $department, string $levelCode, string $academicYear): string
    {
        $path = tempnam(sys_get_temp_dir(), 'promotions').'.xlsx';
        $options = new Options;
        $options->setColumnWidth(18, 1);
        $options->setColumnWidth(30, 2);
        $writer = new Writer($options);
        $writer->openToFile($path);

        if ($report === self::PROMOTION_LIST) {
            $this->promotionListSheet($writer, $this->build->promotionList($department, $levelCode, $academicYear));
        } else {
            $this->outstandingSheets($writer, $this->build->outstandingList($department, $levelCode, $academicYear));
        }

        $writer->close();

        return $path;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function promotionListSheet(Writer $writer, array $data): void
    {
        $writer->getCurrentSheet()->setName('Promotion list');
        $this->heading($writer, $data);
        $writer->addRow(Row::fromValues(['Matric Number', 'Name', 'Outcome', 'What happens', 'CGPA', 'Class', 'Status', 'Outstanding', 'Note'], $this->headingStyle()));

        foreach ($data['groups'] as $group) {
            foreach ($group['rows'] as $row) {
                $writer->addRow(Row::fromValues([
                    $row['matric'], $row['name'], $group['label'], $row['effect'], $row['cgpa'] === null ? '' : (float) $row['cgpa'],
                    $row['class'] ?? '', $row['status'], implode(', ', $row['outstanding']), $row['note'] ?? '',
                ]));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function outstandingSheets(Writer $writer, array $data): void
    {
        $writer->getCurrentSheet()->setName('Students');
        $this->heading($writer, $data);
        $writer->addRow(Row::fromValues(['Matric Number', 'Name', 'Failed this year', 'Outstanding', 'Outstanding units'], $this->headingStyle()));

        foreach ($data['rows'] as $row) {
            $writer->addRow(Row::fromValues([$row['matric'], $row['name'], implode(', ', $row['failed']), implode(', ', $row['outstanding']), $row['outstandingUnits']]));
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('Courses');
        $writer->addRow(Row::fromValues(['Course Code', 'Units', 'Students owing it', 'Of them, from before Lumix'], $this->headingStyle()));

        foreach ($data['courses'] as $course) {
            $writer->addRow(Row::fromValues([$course['code'], $course['units'], $course['students'], $course['beforeLumix']]));
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function heading(Writer $writer, array $data): void
    {
        $writer->addRow(Row::fromValues([$data['schoolName']], (new Style)->setFontBold()));
        $writer->addRow(Row::fromValues(["{$data['title']}: {$data['department']}, {$data['level']}, {$data['year']}"]));
        $writer->addRow(Row::fromValues([($data['isFinal'] ? 'All decided' : "Provisional: {$data['undecided']} not yet decided").' · '.$data['policy']]));
        $writer->addRow(Row::fromValues([]));
    }

    protected function headingStyle(): Style
    {
        return (new Style)->setFontBold()->setBackgroundColor('E8E8E8');
    }
}
