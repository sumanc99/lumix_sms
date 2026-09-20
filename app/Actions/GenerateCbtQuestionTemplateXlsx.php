<?php

namespace App\Actions;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * The blank Excel template for ImportCbtQuestions: a "Questions" sheet with
 * just the column headings (nothing to delete before uploading) and an
 * "Instructions" sheet with the rules and a worked example. Only the first
 * sheet is imported.
 */
class GenerateCbtQuestionTemplateXlsx
{
    public const HEADINGS = ['Question', 'Type', 'Marks', 'Option A', 'Option B', 'Option C', 'Option D', 'Option E', 'Option F', 'Correct Answer'];

    /**
     * @return string path of a temporary .xlsx file the caller must delete
     */
    public function handle(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'cbt').'.xlsx';

        $options = new Options;
        $options->setColumnWidth(60, 1);
        $options->setColumnWidth(14, 2);
        $options->setColumnWidth(8, 3);
        $options->setColumnWidthForRange(22, 4, 9);
        $options->setColumnWidth(16, 10);

        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('Questions');
        $writer->addRow(Row::fromValues(self::HEADINGS, (new Style)->setFontBold()->setBackgroundColor('E8E8E8')));

        $writer->addNewSheetAndMakeItCurrent()->setName('Instructions');

        foreach ([
            'How to fill in the Questions sheet',
            'One question per row, starting on row 2. Do not change the column headings.',
            'Type: mcq (multiple choice) or true_false. Leave blank for mcq.',
            'Marks: a whole number from 1 to 100. Leave blank for 1.',
            'Option A to Option F: the answer choices of a multiple-choice question (at least two, at most six). Leave true/false rows blank here.',
            'Correct Answer: for multiple choice, the letter of the right option (A to F) or its exact text. For true/false, True or False. Only one correct answer is allowed.',
            '',
            'Example (multiple choice):  What is 2 + 2? | mcq | 2 | 3 | 4 | 5 | 6 | | | B',
            'Example (true/false):  The sky is green. | true_false | 1 | | | | | | | False',
            '',
            'Every row is checked before anything is added. Rows with a problem are skipped and listed by row number; fix them and upload again.',
            'A question that is already in the CBT is skipped, so you can safely upload a corrected file again.',
        ] as $line) {
            $writer->addRow(Row::fromValues([$line]));
        }

        $writer->close();

        return $path;
    }
}
