<?php

namespace App\Actions\Results;

use App\Models\OpeningBalance;
use App\Models\OpeningBalanceFailedCourse;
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

    /**
     * Every opening balance of a school, for checking against the school's
     * own records: the figures, the school's CGPA beside Lumix's (CTGP ÷ CTCR)
     * and whether the difference was reviewed, and the outstanding courses,
     * with those not linked to a Lumix course listed apart.
     *
     * @return string path of a temporary .xlsx file the caller must delete
     */
    public function checkReport(int $schoolId): string
    {
        $writer = $this->open($path, 14);
        $heading = (new Style)->setFontBold()->setBackgroundColor('E8E8E8');
        $point = fn (mixed $value): float|string => $value === null ? '' : (float) $value;

        $writer->getCurrentSheet()->setName('Opening balances');
        $writer->addRow(Row::fromValues(['Matric Number', 'Name', 'Department', 'Level', 'CTCR', 'CTCE', 'CTGP', "School's CGPA", 'Lumix CGPA (CTGP ÷ CTCR)', 'CGPA check', 'Review note', 'Outstanding courses', 'Not linked to a Lumix course', 'Locked'], $heading));

        $balances = OpeningBalance::query()
            ->where('school_id', $schoolId)
            ->with(['student.department', 'failedCourses'])
            ->get()
            ->sortBy(fn (OpeningBalance $balance): string => ($balance->student->department?->name ?? '').'|'.$balance->student->matric_number);

        foreach ($balances as $balance) {
            $writer->addRow(Row::fromValues([
                $balance->student->matric_number,
                $balance->student->name,
                $balance->student->department?->name ?? '',
                $balance->student->level ?? '',
                $balance->ctcr,
                $balance->ctce,
                $point($balance->ctgp),
                $point($balance->issued_cgpa),
                $point($balance->computed_cgpa),
                match (true) {
                    $balance->cgpa_matches === null => 'No CGPA given',
                    $balance->cgpa_matches => 'Matches',
                    $balance->mismatch_reviewed_at !== null => 'Differs, reviewed',
                    default => 'Differs: review needed',
                },
                $balance->mismatch_note ?? '',
                $balance->failedCourses->map(fn (OpeningBalanceFailedCourse $course): string => "{$course->course_code} ({$course->credit_units} u)")->implode(', '),
                $balance->failedCourses->reject->isLinked()->map(fn (OpeningBalanceFailedCourse $course): string => "{$course->course_code}: ".(OpeningBalanceFailedCourse::STATUSES[$course->match_status] ?? $course->match_status))->implode('; '),
                $balance->isLocked() ? 'Yes' : '',
            ]));
        }

        if ($balances->isEmpty()) {
            $writer->addRow(Row::fromValues(['No opening balances yet.']));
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
