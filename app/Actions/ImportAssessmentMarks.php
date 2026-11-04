<?php

namespace App\Actions;

use App\Models\AcademicSession;
use App\Models\Assessment;
use App\Models\AssessmentImport;
use App\Models\AssessmentResult;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;

/**
 * Validates an uploaded marks sheet and, only if every check passes, imports
 * it in one transaction. The upload is checked against the hidden signed
 * sheet made at download time, so it must be for this course, this session
 * and this type of assessment; every row must still be the student the sheet
 * was made for; and every student must still be registered. Any problem
 * rejects the whole file and changes nothing.
 */
class ImportAssessmentMarks
{
    private const MAX_ERRORS = 25;

    /**
     * @return array{imported: int, changed: int, import: AssessmentImport}
     *
     * @throws InvalidMarksSheet
     */
    public function handle(Course $course, User $user, string $type, string $path, string $originalName): array
    {
        Gate::forUser($user)->authorize('recordResults', [$course, $type]);

        [$main, $metaRows] = $this->read($path);
        $errors = [];

        $meta = $this->parseMeta($metaRows, $errors);

        $session = AcademicSession::currentFor($course->school_id);

        if ($errors === []) {
            if (! $session || $meta['session'] !== (string) $session->id) {
                $errors[] = 'This sheet is for a different semester than the current one. Download a fresh sheet.';
            }

            if ($meta['course'] !== (string) $course->id) {
                $errors[] = 'This sheet is for a different course.';
            }

            if ($meta['type'] !== $type) {
                $errors[] = 'This sheet is for a different kind of assessment ('.$meta['type'].').';
            }
        }

        if ($errors !== []) {
            throw new InvalidMarksSheet($errors);
        }

        $assessments = $this->checkAssessments($course, $session, $type, $meta, $errors);
        $registrations = $this->checkStudents($course, $session, $meta, $errors);
        $entries = $this->readMarks($main, $meta, $assessments, $errors);

        if ($errors !== []) {
            throw new InvalidMarksSheet(array_slice($errors, 0, self::MAX_ERRORS));
        }

        return DB::transaction(function () use ($course, $session, $user, $originalName, $path, $entries, $assessments, $registrations): array {
            $import = AssessmentImport::create([
                'course_id' => $course->id,
                'academic_session_id' => $session->id,
                'uploaded_by' => $user->id,
                'file_name' => mb_substr($originalName, 0, 255),
                'file_hash' => hash_file('sha256', $path),
            ]);

            $imported = 0;
            $changed = 0;

            foreach ($entries as $assessmentId => $scores) {
                $imported += count($scores);
                $changed += AssessmentResult::recordMany(
                    $assessments[$assessmentId],
                    collect($scores)->map(fn (float $score, int $registrationId): array => ['registration' => $registrations[$registrationId], 'score' => $score])->values()->all(),
                    $user,
                    $import,
                );
            }

            $import->update(['marks_imported' => $imported, 'marks_changed' => $changed]);

            return ['imported' => $imported, 'changed' => $changed, 'import' => $import];
        });
    }

    /**
     * @return array{0: array<int, array<int, mixed>>, 1: array<int, array<int, string>>} main sheet rows and meta rows
     */
    protected function read(string $path): array
    {
        $reader = new Reader;
        $main = [];
        $meta = [];

        try {
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $cells = $row->toArray();

                    if ($sheet->getName() === GenerateMarksSheetXlsx::META_SHEET) {
                        $meta[] = self::withoutTrailingBlanks(array_map(fn ($value): string => (string) $value, $cells));
                    } elseif ($sheet->getName() === GenerateMarksSheetXlsx::MAIN_SHEET) {
                        $main[] = $cells;
                    }
                }
            }

            $reader->close();
        } catch (Throwable) {
            throw new InvalidMarksSheet(['The file could not be read. Upload the .xlsx sheet you downloaded from the system.']);
        }

        if ($meta === [] || $main === []) {
            throw new InvalidMarksSheet(['This is not a marks sheet from the system. Download the sheet, fill it in, and upload that same file.']);
        }

        return [$main, $meta];
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     * @param  array<int, string>  $errors
     * @return array{course: string, session: string, type: string, assessments: array<int, array<int, string>>, students: array<int, array<int, string>>}
     */
    protected function parseMeta(array $rows, array &$errors): array
    {
        $signature = null;
        $signed = [];
        $meta = ['course' => '', 'session' => '', 'type' => '', 'assessments' => [], 'students' => []];

        foreach ($rows as $row) {
            match ($row[0] ?? '') {
                'signature' => $signature = $row[1] ?? '',
                'generated' => null,
                default => $signed[] = $row,
            };

            match ($row[0] ?? '') {
                'course', 'session', 'type' => $meta[$row[0]] = $row[1] ?? '',
                'assessment' => $meta['assessments'][] = $row,
                'student' => $meta['students'][] = $row,
                default => null,
            };
        }

        if ($signature === null || ! hash_equals(GenerateMarksSheetXlsx::sign($signed), $signature)) {
            $errors[] = 'This sheet has been altered or was not made by the system. Download a fresh sheet and enter the marks in it.';
        }

        return $meta;
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<int, string>  $errors
     * @return array<int, Assessment> assessments keyed by id
     */
    protected function checkAssessments(Course $course, AcademicSession $session, string $type, array $meta, array &$errors): array
    {
        $found = Assessment::query()
            ->where('course_id', $course->id)
            ->where('academic_session_id', $session->id)
            ->where('type', $type)
            ->whereIn('id', array_column($meta['assessments'], 1))
            ->get()
            ->keyBy('id');

        foreach ($meta['assessments'] as [, $id, $label, $max, $kind]) {
            $assessment = $found->get((int) $id);

            if (! $assessment) {
                $errors[] = "\"{$label}\" no longer exists for this course. Download a fresh sheet.";

                continue;
            }

            if ($kind !== 'editable') {
                continue;
            }

            if ($assessment->source !== Assessment::SOURCE_MANUAL || $assessment->status !== Assessment::STATUS_OPEN) {
                $errors[] = "\"{$assessment->title}\" has been finalized or is not manually recorded, so its marks cannot be changed.";
            } elseif ((float) $assessment->max_score !== (float) $max) {
                $errors[] = "The maximum for \"{$assessment->title}\" changed since this sheet was downloaded. Download a fresh sheet.";
            }
        }

        return $found->all();
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<int, string>  $errors
     * @return array<int, CourseRegistration> approved registrations keyed by id
     */
    protected function checkStudents(Course $course, AcademicSession $session, array $meta, array &$errors): array
    {
        $registrations = CourseRegistration::query()
            ->where('course_id', $course->id)
            ->where('academic_session_id', $session->id)
            ->where('status', 'approved')
            ->whereIn('id', array_column($meta['students'], 2))
            ->get()
            ->keyBy('id');

        foreach ($meta['students'] as [, $studentId, $registrationId, $matric, $name]) {
            $registration = $registrations->get((int) $registrationId);

            if (! $registration || $registration->student_id !== (int) $studentId) {
                $errors[] = "{$name} ({$matric}) no longer has an approved registration for this course.";
            }
        }

        return $registrations->all();
    }

    /**
     * Reads the marks from the visible sheet, checking each row is the student
     * the sheet was made for. Blank cells are left unchanged.
     *
     * @param  array<int, array<int, mixed>>  $main
     * @param  array<string, mixed>  $meta
     * @param  array<int, Assessment>  $assessments
     * @param  array<int, string>  $errors
     * @return array<int, array<int, float>> scores per assessment id, keyed by registration id
     */
    protected function readMarks(array $main, array $meta, array $assessments, array &$errors): array
    {
        $headerIndex = null;

        foreach ($main as $index => $cells) {
            if (trim((string) ($cells[0] ?? '')) === 'S/N') {
                $headerIndex = $index;
                break;
            }
        }

        if ($headerIndex === null) {
            $errors[] = 'The column headings were not found. Do not delete or move the heading row.';

            return [];
        }

        $header = array_map(fn ($value): string => trim((string) $value), $main[$headerIndex]);

        $editable = [];
        foreach ($meta['assessments'] as [, $id, $label, $max, $kind, $column]) {
            if (($header[(int) $column - 1] ?? null) !== $label) {
                $errors[] = "The column for \"{$label}\" was renamed, moved or removed. Use the sheet as downloaded.";
            } elseif ($kind === 'editable' && isset($assessments[(int) $id])) {
                $editable[] = ['id' => (int) $id, 'label' => $label, 'max' => (float) $max, 'index' => (int) $column - 1];
            }
        }

        $rows = array_values(array_filter(
            array_slice($main, $headerIndex + 1),
            fn (array $cells): bool => collect($cells)->contains(fn ($value): bool => trim((string) $value) !== ''),
        ));

        if (count($rows) !== count($meta['students'])) {
            $errors[] = 'The number of students changed (expected '.count($meta['students']).', found '.count($rows).'). Do not add, remove or re-order rows.';

            return [];
        }

        $scores = [];

        foreach ($meta['students'] as $i => [, , $registrationId, $matric, $name]) {
            $cells = $rows[$i];

            if (trim((string) ($cells[1] ?? '')) !== $name || trim((string) ($cells[2] ?? '')) !== $matric) {
                $errors[] = 'Row '.($i + 1).': the student is not '.$name.' ('.$matric.'). Rows must stay in the order they were downloaded.';

                continue;
            }

            foreach ($editable as $column) {
                $value = $cells[$column['index']] ?? null;
                $value = is_string($value) ? trim($value) : $value;

                if ($value === null || $value === '') {
                    continue;
                }

                if (! is_numeric($value)) {
                    $errors[] = "{$name} ({$matric}): \"{$column['label']}\" must be a number.";

                    continue;
                }

                $score = round((float) $value, 2);

                if ($score < 0 || $score > $column['max']) {
                    $errors[] = "{$name} ({$matric}): {$column['label']} must be between 0 and {$column['max']} (found {$score}).";

                    continue;
                }

                $scores[$column['id']][(int) $registrationId] = $score;
            }
        }

        return $scores;
    }

    /**
     * Spreadsheet programs (LibreOffice, Excel, Google Sheets) pad every row
     * of a sheet they re-save with empty cells up to its widest row. Those
     * are dropped so a sheet that was only filled in and saved still matches
     * its signature; any real change to a value still does not.
     *
     * @param  array<int, string>  $cells
     * @return array<int, string>
     */
    private static function withoutTrailingBlanks(array $cells): array
    {
        while ($cells !== [] && end($cells) === '') {
            array_pop($cells);
        }

        return $cells;
    }
}
