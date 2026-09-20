<?php

namespace App\Actions;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Options\PageOrientation;
use OpenSpout\Writer\XLSX\Options\PageSetup;
use OpenSpout\Writer\XLSX\Options\PaperSize;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The Excel version of a CBT score sheet: real cells and numeric scores, one
 * row per student who took the CBT.
 */
class GenerateCbtScoreSheetXlsx
{
    private const HEADINGS = ['S/N', 'Matric Number', 'Student Name', 'Course', 'Level', 'CBT Title', 'CBT Type', 'Score Obtained', 'Maximum Score', 'Percentage', 'Submitted At'];

    /**
     * @param  array<string, mixed>  $sheet  from BuildCbtScoreSheet
     * @return string path of a temporary .xlsx file the caller must delete
     */
    public function handle(array $sheet): string
    {
        $path = tempnam(sys_get_temp_dir(), 'cbt').'.xlsx';
        $columns = count(self::HEADINGS);

        $options = new Options;
        foreach ([6, 18, 30, 12, 14, 30, 11, 15, 15, 12, 20] as $index => $width) {
            $options->setColumnWidth($width, $index + 1);
        }
        $options->setPageSetup(new PageSetup(PageOrientation::LANDSCAPE, PaperSize::A4, fitToWidth: 1));
        foreach ([1, 2] as $row) {
            $options->mergeCells(0, $row, $columns - 1, $row);
        }

        $border = new Border(
            new BorderPart(Border::TOP, Color::BLACK), new BorderPart(Border::BOTTOM, Color::BLACK),
            new BorderPart(Border::LEFT, Color::BLACK), new BorderPart(Border::RIGHT, Color::BLACK),
        );
        $centre = CellAlignment::CENTER;
        $cell = (new Style)->setBorder($border);
        $cellCentre = (new Style)->setBorder($border)->setCellAlignment($centre);
        $head = (new Style)->setFontBold()->setBorder($border)->setBackgroundColor('E8E8E8')->setCellAlignment($centre)->setShouldWrapText();
        $bold = (new Style)->setFontBold();

        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('CBT Scores');

        $writer->addRow(Row::fromValues([$sheet['schoolName']], (new Style)->setFontBold()->setFontSize(16)->setCellAlignment($centre)));
        $writer->addRow(Row::fromValues(['CBT SCORE SHEET'], (new Style)->setFontBold()->setFontSize(13)->setCellAlignment($centre)));

        foreach ([
            ['CBT', $sheet['cbtTitle'], 'Type', $sheet['type']],
            ['Course', $sheet['courseCode'].' — '.$sheet['courseTitle'], 'Level', $sheet['level']],
            ['Session', $sheet['session'], 'Semester', $sheet['semester']],
        ] as [$a, $b, $c, $d]) {
            $writer->addRow(new Row([Cell::fromValue($a, $bold), Cell::fromValue($b), Cell::fromValue(''), Cell::fromValue(''), Cell::fromValue(''), Cell::fromValue(''), Cell::fromValue($c, $bold), Cell::fromValue($d)]));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(self::HEADINGS, $head));

        foreach ($sheet['rows'] as $row) {
            $writer->addRow(new Row([
                Cell::fromValue($row['sn'], $cellCentre),
                Cell::fromValue($row['matric'], $cell),
                Cell::fromValue($row['name'], $cell),
                Cell::fromValue($row['course'], $cell),
                Cell::fromValue($row['level'], $cell),
                Cell::fromValue($row['cbt'], $cell),
                Cell::fromValue($row['type'], $cellCentre),
                Cell::fromValue($row['score'], $cellCentre),
                Cell::fromValue($row['max'], $cellCentre),
                Cell::fromValue($row['percent'], $cellCentre),
                Cell::fromValue($row['submitted_at']?->format('Y-m-d H:i') ?? '', $cellCentre),
            ]));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues([count($sheet['rows']).' of '.$sheet['registered'].' registered students took this CBT. Scores are the official results recorded from finalized attempts. Generated '.$sheet['generatedOn'].' by '.$sheet['generatedBy'].'.']));
        $writer->close();

        return $path;
    }
}
