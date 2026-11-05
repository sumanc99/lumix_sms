<?php

namespace App\Actions\Results;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The opening-balance spreadsheets: the blank two-sheet template with its
 * instructions, and the report of what an import found (errors and
 * warnings, one tab each).
 */
class GenerateOpeningBalanceXlsx
{
    /**
     * What every sheet's reader is told, in the template and on the import
     * screen.
     *
     * @var array<int, string>
     */
    public const INSTRUCTIONS = [
        'One row per student on "Balances"; one row per failed course not yet passed on "Outstanding courses". Start on row 2 and keep the headings.',
        'Matric Number: as in Lumix. Department Code: only needed when two students share a matric number.',
        'CTCR: total credit units registered before Lumix. CTCE: total credit units earned (passed). CTGP: total grade points (units × grade point). Whole numbers for units; CTGP up to 2 decimals.',
        'CGPA: the CGPA the school issued. Optional, but recommended: it is checked against CTGP ÷ CTCR, and a difference has to be reviewed before the student\'s results can be compiled.',
        'Outstanding courses: list only failed courses the student has NOT passed since. Their units and grade points must already be counted inside CTCR and CTGP (not inside CTCE).',
        'For each student, the outstanding courses\' units can\'t add up to more than CTCR − CTCE.',
        'Course Code: write it exactly as the course is coded in Lumix for the student\'s own department (e.g. GST101 as the department has it), so it can be linked; spaces and capitals don\'t matter. A code that doesn\'t match is still kept as outstanding and can be linked later.',
        'Grade Point: the failing grade point the student got (e.g. 0 for F).',
        'Nothing is imported if any row has an error; you get a report listing them. Students who already have an opening balance are replaced, which needs a reason.',
    ];

    /**
     * @return string path of a temporary .xlsx file the caller must delete
     */
    public function template(): string
    {
        $writer = $this->open($path, 7);
        $heading = (new Style)->setFontBold()->setBackgroundColor('E8E8E8');

        $writer->getCurrentSheet()->setName(ImportOpeningBalances::BALANCES);
        $writer->addRow(Row::fromValues(ImportOpeningBalances::BALANCE_COLUMNS, $heading));

        $writer->addNewSheetAndMakeItCurrent()->setName(ImportOpeningBalances::OUTSTANDING);
        $writer->addRow(Row::fromValues(ImportOpeningBalances::OUTSTANDING_COLUMNS, $heading));

        $writer->addNewSheetAndMakeItCurrent()->setName('Instructions');

        foreach (self::INSTRUCTIONS as $line) {
            $writer->addRow(Row::fromValues([$line]));
        }

        $writer->close();

        return $path;
    }

    /**
     * @param  array<int, array{sheet: string, row: int, matric: string, message: string}>  $errors
     * @param  array<int, array{sheet: string, row: int, matric: string, message: string}>  $warnings
     * @return string path of a temporary .xlsx file the caller must delete
     */
    public function report(array $errors, array $warnings): string
    {
        $writer = $this->open($path, 4);
        $heading = (new Style)->setFontBold()->setBackgroundColor('E8E8E8');

        foreach (['Errors' => $errors, 'Warnings' => $warnings] as $name => $entries) {
            $name === 'Errors'
                ? $writer->getCurrentSheet()->setName($name)
                : $writer->addNewSheetAndMakeItCurrent()->setName($name);

            $writer->addRow(Row::fromValues(['Sheet', 'Row', 'Matric Number', 'Problem'], $heading));

            if ($entries === []) {
                $writer->addRow(Row::fromValues(['', '', '', $name === 'Errors' ? 'No errors.' : 'No warnings.']));
            }

            foreach ($entries as $entry) {
                $writer->addRow(Row::fromValues([$entry['sheet'], $entry['row'] > 0 ? $entry['row'] : '', $entry['matric'], $entry['message']]));
            }
        }

        $writer->close();

        return $path;
    }

    private function open(?string &$path, int $columns): Writer
    {
        $path = tempnam(sys_get_temp_dir(), 'opening').'.xlsx';

        $options = new Options;
        $options->setColumnWidthForRange(20, 1, $columns);
        $options->setColumnWidth(100, $columns);

        $writer = new Writer($options);
        $writer->openToFile($path);

        return $writer;
    }
}
