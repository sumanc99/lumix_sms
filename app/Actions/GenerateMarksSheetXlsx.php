<?php

namespace App\Actions;

use App\Models\AcademicSession;
use App\Models\Assessment;
use App\Models\AssessmentResult;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\Level;
use App\Models\User;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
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
 * The Excel marks sheet a lecturer (or, for exams, the Exam Officer or HOD)
 * fills in and uploads back. One column per assessment of the course in the
 * current session; existing marks are pre-filled, CBT and finalized columns
 * are read-only. A hidden, signed "meta" sheet records exactly which course,
 * session, assessments and students the sheet is for, so the upload can be
 * checked against it and a mark can never land on the wrong student.
 */
class GenerateMarksSheetXlsx
{
    public const MAIN_SHEET = 'Marks';

    public const META_SHEET = 'meta';

    /** Row of the column headings in the main sheet (school, title, note, 4 detail rows, blank, then headings). */
    public const HEADER_ROW = 9;

    /**
     * @return string path of a temporary .xlsx file the caller must delete
     */
    public function handle(Course $course, User $user, string $type): string
    {
        Gate::forUser($user)->authorize('recordResults', [$course, $type]);

        $session = AcademicSession::currentFor($course->school_id)
            ?? throw new DomainException('There is no current academic session.');

        $assessments = Assessment::query()
            ->where('course_id', $course->id)
            ->where('academic_session_id', $session->id)
            ->where('type', $type)
            ->orderBy('id')
            ->get();

        $label = $type === Assessment::TYPE_TEST ? 'CA' : 'exam';

        if ($assessments->where('source', Assessment::SOURCE_LECTURER)->isEmpty()) {
            throw new DomainException("Create the {$label} assessments for this course first, then download the sheet.");
        }

        if ($assessments->where('source', Assessment::SOURCE_LECTURER)->where('status', Assessment::STATUS_OPEN)->isEmpty()) {
            throw new DomainException("Every {$label} assessment for this course has been finalized, so there is nothing to fill in.");
        }

        $registrations = CourseRegistration::query()
            ->where('course_id', $course->id)
            ->where('academic_session_id', $session->id)
            ->where('status', 'approved')
            ->with('student.department')
            ->get()
            ->sortBy(fn (CourseRegistration $registration): string => mb_strtolower($registration->student->name))
            ->values();

        if ($registrations->isEmpty()) {
            throw new DomainException('No approved students are registered for this course yet.');
        }

        $scores = AssessmentResult::query()
            ->whereIn('assessment_id', $assessments->pluck('id'))
            ->get(['assessment_id', 'student_id', 'score'])
            ->groupBy('assessment_id')
            ->map(fn ($group) => $group->pluck('score', 'student_id'));

        return $this->write($course, $user, $session, $type, $assessments, $registrations, $scores);
    }

    /**
     * @param  Collection<int, Assessment>  $assessments
     * @param  Collection<int, CourseRegistration>  $registrations
     * @param  Collection<int, Collection<int, mixed>>  $scores
     */
    protected function write($course, User $user, AcademicSession $session, string $type, $assessments, $registrations, $scores): string
    {
        $shared = $course->scope !== Course::SCOPE_DEPARTMENT;
        $firstMark = $shared ? 5 : 4; // 1-based column of the first assessment
        $lastMark = $firstMark + $assessments->count() - 1;
        $totalColumn = $lastMark + 1;

        $columns = $assessments->values()->map(fn (Assessment $assessment, int $index): array => [
            'assessment' => $assessment,
            'column' => $firstMark + $index,
            'editable' => $assessment->source === Assessment::SOURCE_LECTURER && $assessment->status === Assessment::STATUS_OPEN,
            'label' => self::columnLabel($assessment),
        ]);

        $path = tempnam(sys_get_temp_dir(), 'marks').'.xlsx';

        $options = new Options;
        $options->setColumnWidth(6, 1);
        $options->setColumnWidth(32, 2);
        $options->setColumnWidth(18, 3);
        $options->setColumnWidthForRange(16, 4, $totalColumn);
        $options->setPageSetup(new PageSetup(PageOrientation::PORTRAIT, PaperSize::A4, fitToWidth: 1));
        foreach ([1, 2, 3] as $row) {
            $options->mergeCells(0, $row, $totalColumn - 1, $row);
        }

        $border = new Border(
            new BorderPart(Border::TOP, Color::BLACK), new BorderPart(Border::BOTTOM, Color::BLACK),
            new BorderPart(Border::LEFT, Color::BLACK), new BorderPart(Border::RIGHT, Color::BLACK),
        );
        $centre = CellAlignment::CENTER;
        $school = (new Style)->setFontBold()->setFontSize(16)->setCellAlignment($centre);
        $titleStyle = (new Style)->setFontBold()->setFontSize(13)->setCellAlignment($centre);
        $note = (new Style)->setFontItalic()->setCellAlignment($centre);
        $bold = (new Style)->setFontBold();
        $head = (new Style)->setFontBold()->setBorder($border)->setBackgroundColor('E8E8E8')->setCellAlignment($centre)->setShouldWrapText();
        $cell = (new Style)->setBorder($border);
        $cellCentre = (new Style)->setBorder($border)->setCellAlignment($centre);
        $locked = (new Style)->setBorder($border)->setCellAlignment($centre)->setBackgroundColor('EFEFEF');

        $writer = new Writer($options);
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName(self::MAIN_SHEET);

        $title = $type === Assessment::TYPE_TEST ? 'CONTINUOUS ASSESSMENT (CA) MARKS SHEET' : 'EXAM MARKS SHEET';
        $level = Level::optionsForSchool($course->school_id)[$course->level_code] ?? (string) $course->level_code;

        $writer->addRow(Row::fromValues([$course->school->name], $school));
        $writer->addRow(Row::fromValues([$title], $titleStyle));
        $writer->addRow(Row::fromValues(['Type each mark in the white cells. Grey columns (CBT or finalized) are read-only. Do not add, remove, rename or re-order rows or columns.'], $note));

        foreach ([
            ['Course Code', $course->code, 'Course Title', $course->title],
            ['Lecturer/Officer', $user->name, 'Session', $session->name],
            ['Semester', $session->semester ? ucfirst($session->semester).' Semester' : '—', 'Level', $level],
            ['Faculty', $course->faculty?->name ?? '—', 'Department', $course->department?->name ?? ($course->scope === Course::SCOPE_FACULTY ? 'Faculty elective (shared)' : 'School-wide elective')],
        ] as [$a, $b, $c, $d]) {
            $writer->addRow(new Row([Cell::fromValue($a, $bold), Cell::fromValue($b), Cell::fromValue(''), Cell::fromValue($c, $bold), Cell::fromValue($d)]));
        }

        $writer->addRow(Row::fromValues([]));

        $header = ['S/N', 'Student Name', 'Matric Number'];
        if ($shared) {
            $header[] = 'Department';
        }
        foreach ($columns as $column) {
            $header[] = $column['label'];
        }
        $header[] = 'Total';
        $writer->addRow(Row::fromValues($header, $head));

        $first = self::column($firstMark);
        $last = self::column($lastMark);

        foreach ($registrations as $index => $registration) {
            $student = $registration->student;
            $rowNumber = self::HEADER_ROW + 1 + $index;
            $cells = [Cell::fromValue($index + 1, $cellCentre), Cell::fromValue($student->name, $cell), Cell::fromValue($student->matric_number, $cell)];

            if ($shared) {
                $cells[] = Cell::fromValue($student->department?->name ?? '—', $cell);
            }

            foreach ($columns as $column) {
                $score = $scores->get($column['assessment']->id)?->get($student->id);
                $cells[] = Cell::fromValue($score === null ? '' : (float) $score, $column['editable'] ? $cellCentre : $locked);
            }

            $cells[] = new FormulaCell("=SUM({$first}{$rowNumber}:{$last}{$rowNumber})", $cellCentre, 0);
            $writer->addRow(new Row($cells));
        }

        // hidden, signed record of what this sheet is for
        $writer->addNewSheetAndMakeItCurrent()->setName(self::META_SHEET)->setIsVisible(false);

        $meta = [['course', (string) $course->id], ['session', (string) $session->id], ['type', $type]];

        foreach ($columns as $column) {
            $a = $column['assessment'];
            $meta[] = ['assessment', (string) $a->id, $column['label'], (string) (float) $a->max_score, $column['editable'] ? 'editable' : 'readonly', (string) $column['column']];
        }

        foreach ($registrations as $registration) {
            $meta[] = ['student', (string) $registration->student_id, (string) $registration->id, $registration->student->matric_number, $registration->student->name];
        }

        foreach ($meta as $row) {
            $writer->addRow(Row::fromValues($row));
        }

        $writer->addRow(Row::fromValues(['generated', now()->toIso8601String()]));
        $writer->addRow(Row::fromValues(['signature', self::sign($meta)]));
        $writer->close();

        return $path;
    }

    public static function columnLabel(Assessment $assessment): string
    {
        $max = rtrim(rtrim(number_format((float) $assessment->max_score, 2, '.', ''), '0'), '.');

        return "{$assessment->title} (/{$max})".match (true) {
            $assessment->source === Assessment::SOURCE_CBT => ' [CBT]',
            $assessment->status === Assessment::STATUS_FINALIZED => ' [final]',
            default => '',
        };
    }

    /**
     * HMAC over the meta rows (everything except the timestamp and the
     * signature itself), keyed with the application key.
     *
     * @param  array<int, array<int, string>>  $rows
     */
    public static function sign(array $rows): string
    {
        $canonical = collect($rows)->map(fn (array $row): string => implode("\x1f", $row))->implode("\x1e");

        return hash_hmac('sha256', $canonical, (string) config('app.key'));
    }

    public static function column(int $number): string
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
