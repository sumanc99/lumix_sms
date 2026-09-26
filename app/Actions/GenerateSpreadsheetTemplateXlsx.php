<?php

namespace App\Actions;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The blank Excel template for a bulk-import page: a data sheet with just
 * the column headings (nothing to delete before uploading) and an
 * "Instructions" sheet with the rules. Only the first sheet is imported.
 * Shared by every bulk-create page (Faculties, Departments, Students,
 * Courses, ...); GenerateCbtQuestionTemplateXlsx keeps its own version
 * because it also sets custom per-column widths.
 */
class GenerateSpreadsheetTemplateXlsx
{
    /**
     * @param  array<int, string>  $headings
     * @param  array<int, string>  $instructions
     * @return string path of a temporary .xlsx file the caller must delete
     */
    public function handle(string $sheetName, array $headings, array $instructions): string
    {
        $path = tempnam(sys_get_temp_dir(), 'template').'.xlsx';

        $options = new Options;
        $options->setColumnWidthForRange(22, 1, count($headings));

        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName($sheetName);
        $writer->addRow(Row::fromValues($headings, (new Style)->setFontBold()->setBackgroundColor('E8E8E8')));

        $writer->addNewSheetAndMakeItCurrent()->setName('Instructions');

        foreach ($instructions as $line) {
            $writer->addRow(Row::fromValues([$line]));
        }

        $writer->close();

        return $path;
    }
}
