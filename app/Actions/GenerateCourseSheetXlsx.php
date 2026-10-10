<?php

namespace App\Actions;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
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
 * Editable .xlsx versions of the attendance and CA sheets, written with
 * OpenSpout (already used for the spreadsheet imports). The mark cells are
 * real empty cells for the Admin/Exam Officer to fill in; the totals are live
 * formulas. Spreadsheets cannot carry the school logo, so the school name
 * heads the sheet.
 */
class GenerateCourseSheetXlsx
{
    /**
     * @param  array<string, mixed>  $sheet  from BuildCourseSheet
     * @return string path of a temporary .xlsx file the caller must delete
     */
    public function attendance(array $sheet, int $dates): string
    {
        $extra = $sheet['showDepartment'] ? 1 : 0;
        $first = 4 + $extra;
        $last = $first + $dates - 1;

        $header = ['S/N', 'Student Name', 'Matric Number'];
        if ($extra) {
            $header[] = 'Department';
        }
        foreach (range(1, $dates) as $n) {
            $header[] = "Date {$n}";
        }
        $header[] = 'Total Present';

        return $this->write(
            $sheet,
            title: 'ATTENDANCE SHEET',
            note: 'Type the date over each "Date" heading, then enter P (present) or A (absent) for each student. Total Present counts the P entries.',
            header: $header,
            markColumns: range($first, $last),
            totalFormula: fn (int $row): string => sprintf('=COUNTIF(%s%d:%s%d,"P")', $this->column($first), $row, $this->column($last), $row),
            landscape: true,
        );
    }

    /**
     * @param  array<string, mixed>  $sheet
     */
    public function ca(array $sheet, int $assessments, ?int $maxScore): string
    {
        $extra = $sheet['showDepartment'] ? 1 : 0;
        $first = 4 + $extra;
        $last = $first + $assessments - 1;

        $header = ['S/N', 'Student Name', 'Matric Number'];
        if ($extra) {
            $header[] = 'Department';
        }
        foreach (range(1, $assessments) as $n) {
            $header[] = "CA {$n}".($maxScore ? " (/{$maxScore})" : '');
        }
        $header[] = 'Total CA'.($maxScore ? ' (/'.($maxScore * $assessments).')' : '');

        return $this->write(
            $sheet,
            title: 'CONTINUOUS ASSESSMENT (CA) SHEET',
            note: 'Enter each student\'s score in the CA columns. Total CA adds them up automatically.',
            header: $header,
            markColumns: range($first, $last),
            totalFormula: fn (int $row): string => sprintf('=SUM(%s%d:%s%d)', $this->column($first), $row, $this->column($last), $row),
            landscape: false,
        );
    }

    /**
     * @param  array<string, mixed>  $sheet
     * @param  array<int, string>  $header
     * @param  array<int, int>  $markColumns  1-based columns the Admin/Exam Officer fills in
     * @param  callable(int): string  $totalFormula  formula for a student's row number
     */
    protected function write(array $sheet, string $title, string $note, array $header, array $markColumns, callable $totalFormula, bool $landscape): string
    {
        $columns = count($header);
        $path = tempnam(sys_get_temp_dir(), 'sheet').'.xlsx';

        $options = new Options;
        $options->setColumnWidth(6, 1);
        $options->setColumnWidth(32, 2);
        $options->setColumnWidth(18, 3);
        $options->setColumnWidthForRange($sheet['showDepartment'] ? 14 : 10, 4, $columns);
        $options->setPageSetup(new PageSetup($landscape ? PageOrientation::LANDSCAPE : PageOrientation::PORTRAIT, PaperSize::A4, fitToWidth: 1));
        $options->mergeCells(0, 1, $columns - 1, 1);
        $options->mergeCells(0, 2, $columns - 1, 2);
        $options->mergeCells(0, 3, $columns - 1, 3);

        $border = new Border(
            new BorderPart(Border::TOP, Color::BLACK),
            new BorderPart(Border::BOTTOM, Color::BLACK),
            new BorderPart(Border::LEFT, Color::BLACK),
            new BorderPart(Border::RIGHT, Color::BLACK),
        );
        $centre = (new Style)->setCellAlignment(CellAlignment::CENTER);
        $school = (new Style)->setFontBold()->setFontSize(16)->setCellAlignment(CellAlignment::CENTER);
        $titleStyle = (new Style)->setFontBold()->setFontSize(13)->setCellAlignment(CellAlignment::CENTER);
        $bold = (new Style)->setFontBold();
        $head = (new Style)->setFontBold()->setBorder($border)->setBackgroundColor('E8E8E8')->setCellAlignment(CellAlignment::CENTER)->setShouldWrapText();
        $cell = (new Style)->setBorder($border);
        $cellCentre = (new Style)->setBorder($border)->setCellAlignment(CellAlignment::CENTER);

        $writer = new Writer($options);
        $writer->openToFile($path);

        $writer->addRow(Row::fromValues([$sheet['schoolName']], $school));
        $writer->addRow(Row::fromValues([$title], $titleStyle));
        $writer->addRow(Row::fromValues([$note], (new Style)->setFontItalic()->setCellAlignment(CellAlignment::CENTER)));

        foreach ([
            ['Faculty', $sheet['faculty'], 'Department', $sheet['department']],
            ['Course Code', $sheet['courseCode'], 'Course Title', $sheet['courseTitle']],
            ['Prepared By', $sheet['preparedByName'], 'Session', $sheet['session']],
            ['Semester', $sheet['semester'], 'Level', $sheet['level']],
        ] as [$labelA, $valueA, $labelB, $valueB]) {
            $writer->addRow(new Row([
                Cell::fromValue($labelA, $bold), Cell::fromValue($valueA), Cell::fromValue(''),
                Cell::fromValue($labelB, $bold), Cell::fromValue($valueB),
            ]));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues($header, $head));

        $headerRow = 9; // 3 title rows + 4 detail rows + 1 blank row, then the header
        foreach ($sheet['students'] as $index => $student) {
            $rowNumber = $headerRow + 1 + $index;
            $cells = [
                Cell::fromValue($index + 1, $cellCentre),
                Cell::fromValue($student['name'], $cell),
                Cell::fromValue($student['matric'], $cell),
            ];

            if ($sheet['showDepartment']) {
                $cells[] = Cell::fromValue($student['department'], $cell);
            }

            foreach ($markColumns as $ignored) {
                $cells[] = Cell::fromValue('', $cellCentre);
            }

            $cells[] = new FormulaCell($totalFormula($rowNumber), $cellCentre, 0);

            $writer->addRow(new Row($cells));
        }

        $writer->close();

        return $path;
    }

    /**
     * Excel column letter for a 1-based column number.
     */
    protected function column(int $number): string
    {
        $letters = '';

        while ($number > 0) {
            $number--;
            $letters = chr(65 + $number % 26).$letters;
            $number = intdiv($number, 26);
        }

        return $letters;
    }
}
