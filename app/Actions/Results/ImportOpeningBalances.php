<?php

namespace App\Actions\Results;

use App\Actions\Results\Engine\GradeBand;
use App\Actions\Results\Engine\PolicySnapshot;
use App\Actions\Results\Engine\Scaled;
use App\Actions\Results\Engine\Totals;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Department;
use App\Models\OpeningBalance;
use App\Models\OpeningBalanceChange;
use App\Models\OpeningBalanceFailedCourse;
use App\Models\OpeningBalanceImport;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;

/**
 * Imports continuing students' opening balances from the two-sheet template
 * (Balances, Outstanding courses). Every row is checked first; any error and
 * nothing is saved. Warnings don't stop the import and are reported with it.
 * Balances that exist and aren't locked are replaced, which needs a reason.
 * Outstanding course codes are matched to Lumix courses (compared without
 * spaces or case, stored as written), never guessed: only a single course
 * of the student's own department, or a shared course open to it, matches.
 */
class ImportOpeningBalances
{
    public const BALANCES = 'Balances';

    public const OUTSTANDING = 'Outstanding courses';

    public const BALANCE_COLUMNS = ['Matric Number', 'Department Code', 'CTCR', 'CTCE', 'CTGP', 'CGPA'];

    public const OUTSTANDING_COLUMNS = ['Matric Number', 'Department Code', 'Course Code', 'Credit Units', 'Grade Point'];

    /** @var array<int, array{sheet: string, row: int, matric: string, message: string}> */
    private array $errors = [];

    /** @var array<int, array{sheet: string, row: int, matric: string, message: string}> */
    private array $warnings = [];

    public function __construct(private readonly ResolveResultPolicy $policies) {}

    /**
     * @return array{imported: bool, errors: array<int, array{sheet: string, row: int, matric: string, message: string}>, warnings: array<int, array{sheet: string, row: int, matric: string, message: string}>, import: ?OpeningBalanceImport}
     */
    public function handle(int $schoolId, User $user, string $path, string $originalName, ?string $reason = null): array
    {
        $this->errors = [];
        $this->warnings = [];

        $sheets = $this->read($path);

        if ($this->errors !== []) {
            return $this->result(null);
        }

        $session = AcademicSession::currentFor($schoolId);

        if ($session === null || blank($session->academic_year)) {
            $this->error(self::BALANCES, 0, '', 'The school has no current session with an academic year, so the balances can\'t be checked against its result policy. Set one first.');

            return $this->result(null);
        }

        $students = Student::query()->where('school_id', $schoolId)->with(['department.progressionPath', 'openingBalance'])->get();
        $departmentCodes = Department::query()->where('school_id', $schoolId)->whereNotNull('code')->get()->groupBy(fn (Department $department): string => mb_strtolower(trim((string) $department->code)));

        $balances = $this->readBalances($sheets[self::BALANCES], $students, $departmentCodes, $schoolId, (string) $session->academic_year);
        $courses = $this->readOutstanding($sheets[self::OUTSTANDING], $students, $departmentCodes, $balances, $schoolId);

        $replacing = array_filter($balances, fn (array $balance): bool => $balance['student']->openingBalance !== null);

        if ($replacing !== [] && blank($reason)) {
            $this->error(self::BALANCES, 0, '', count($replacing).' student(s) in this file already have an opening balance, which this import would replace. Give a reason for replacing them.');
        }

        if ($this->errors !== []) {
            return $this->result(null);
        }

        $import = DB::transaction(fn (): OpeningBalanceImport => $this->save($schoolId, $user, $path, $originalName, $reason, $balances, $courses));

        return $this->result($import);
    }

    /**
     * @return array<string, array<int, array<string, string>>> rows by sheet, keyed by spreadsheet row number
     */
    protected function read(string $path): array
    {
        $sheets = [];
        $reader = new Reader;

        try {
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $sheet) {
                $name = collect([self::BALANCES, self::OUTSTANDING])->first(fn (string $wanted): bool => mb_strtolower(trim($sheet->getName())) === mb_strtolower($wanted));

                if ($name === null) {
                    continue;
                }

                $headers = null;
                $rows = [];

                foreach ($sheet->getRowIterator() as $number => $row) {
                    $cells = array_map(fn ($value): string => $this->cell($value), $row->toArray());

                    if ($headers === null) {
                        $headers = array_map(fn (string $value): string => mb_strtolower(preg_replace('/\s+/', ' ', $value) ?? ''), $cells);

                        continue;
                    }

                    if (implode('', $cells) === '') {
                        continue;
                    }

                    $rows[(int) $number] = array_combine(
                        array_slice($headers, 0, min(count($headers), count($cells))),
                        array_slice($cells, 0, min(count($headers), count($cells))),
                    ) + array_fill_keys($headers, '');
                }

                $sheets[$name] = ['headers' => $headers ?? [], 'rows' => $rows];
            }

            $reader->close();
        } catch (Throwable) {
            $this->error(self::BALANCES, 0, '', 'The file could not be read. Upload the .xlsx template, filled in.');

            return [];
        }

        foreach ([self::BALANCES => self::BALANCE_COLUMNS, self::OUTSTANDING => self::OUTSTANDING_COLUMNS] as $name => $columns) {
            if (! isset($sheets[$name])) {
                $this->error($name, 0, '', "The \"{$name}\" sheet is missing. Use the template and keep its sheet names.");

                continue;
            }

            $missing = array_diff(array_map('mb_strtolower', $columns), $sheets[$name]['headers']);

            if ($missing !== []) {
                $this->error($name, 1, '', 'Missing column(s): '.implode(', ', $missing).'. Keep the template\'s headings.');
            }
        }

        return array_map(fn (array $sheet): array => $sheet['rows'], $sheets);
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     * @param  Collection<int, Student>  $students
     * @param  Collection<string, Collection<int, Department>>  $departmentCodes
     * @return array<int, array{student: Student, row: int, ctcr: int, ctce: int, ctgp: string, issued: ?string, computed: ?string, snapshot: PolicySnapshot}> keyed by student id
     */
    protected function readBalances(array $rows, Collection $students, Collection $departmentCodes, int $schoolId, string $academicYear): array
    {
        $balances = [];

        foreach ($rows as $number => $row) {
            $matric = $row['matric number'] ?? '';
            $student = $this->student(self::BALANCES, $number, $row, $students, $departmentCodes);

            if ($student === null) {
                continue;
            }

            if (isset($balances[$student->id])) {
                $this->error(self::BALANCES, $number, $matric, "{$student->name} is already on row {$balances[$student->id]['row']}; give each student one row.");

                continue;
            }

            if (! $student->isActive() || blank($student->level)) {
                $this->error(self::BALANCES, $number, $matric, "{$student->name} is ".(! $student->isActive() ? $student->academic_status : 'not on any level').'; opening balances are only for active students with a level.');

                continue;
            }

            if ($student->openingBalance?->isLocked()) {
                $this->error(self::BALANCES, $number, $matric, "{$student->name}'s opening balance is locked (their first Lumix semester is finalized), so it can't be replaced here.");

                continue;
            }

            $ctcr = $this->whole($row['ctcr'] ?? '', 'CTCR', self::BALANCES, $number, $matric);
            $ctce = $this->whole($row['ctce'] ?? '', 'CTCE', self::BALANCES, $number, $matric);
            $ctgp = $this->decimal($row['ctgp'] ?? '', 'CTGP', self::BALANCES, $number, $matric);
            $issued = filled($row['cgpa'] ?? '') ? $this->decimal($row['cgpa'], 'CGPA', self::BALANCES, $number, $matric) : null;

            if ($ctcr === null || $ctce === null || $ctgp === null || (filled($row['cgpa'] ?? '') && $issued === null)) {
                continue;
            }

            $programme = $student->department?->programme_type;
            $snapshot = $this->policies->snapshot($schoolId, $programme, $academicYear);

            if ($snapshot === null) {
                $this->error(self::BALANCES, $number, $matric, 'No result policy is in force for '.(Department::PROGRAMME_TYPES[$programme] ?? 'this programme')." in {$academicYear}, so this balance can't be checked. Activate one first.");

                continue;
            }

            $maxPoint = $snapshot->scale->maxGradePoint;
            $problems = array_filter([
                $ctcr <= 0 ? 'CTCR must be more than 0.' : null,
                $ctce > $ctcr ? "CTCE ({$ctce}) can't be more than CTCR ({$ctcr})." : null,
                $ctgp > $ctcr * $maxPoint ? 'CTGP ('.Scaled::format($ctgp, Scaled::POINT).') is more than CTCR × the maximum grade point ('.Scaled::format($ctcr * $maxPoint, Scaled::POINT).').' : null,
                $issued !== null && $issued > $maxPoint ? 'CGPA can\'t be more than the maximum grade point of '.Scaled::format($maxPoint, Scaled::POINT).'.' : null,
            ]);

            foreach ($problems as $problem) {
                $this->error(self::BALANCES, $number, $matric, $problem);
            }

            if ($problems !== []) {
                continue;
            }

            $computed = Totals::from($ctcr, $ctce, $ctgp, $snapshot->scale)->gpa;

            if ($issued !== null && $computed !== $issued) {
                $this->warning(self::BALANCES, $number, $matric, 'The CGPA given ('.Scaled::format($issued, Scaled::POINT).') is not CTGP ÷ CTCR ('.Scaled::format((int) $computed, Scaled::POINT).'). Their results can\'t be compiled until someone reviews this.');
            }

            if (($firstLevel = $student->department?->progressionPath?->firstLevelCode()) !== null && $student->level === $firstLevel) {
                $this->warning(self::BALANCES, $number, $matric, "{$student->name} is on {$firstLevel}, the first level of their path: a new student normally has no opening balance.");
            }

            $balances[$student->id] = [
                'student' => $student,
                'row' => $number,
                'ctcr' => $ctcr,
                'ctce' => $ctce,
                'ctgp' => Scaled::format($ctgp, Scaled::POINT),
                'issued' => $issued === null ? null : Scaled::format($issued, Scaled::POINT),
                'computed' => $computed === null ? null : Scaled::format($computed, Scaled::POINT),
                'snapshot' => $snapshot,
            ];
        }

        return $balances;
    }

    /**
     * @param  array<int, array<string, string>>  $rows
     * @param  Collection<int, Student>  $students
     * @param  Collection<string, Collection<int, Department>>  $departmentCodes
     * @param  array<int, array<string, mixed>>  $balances
     * @return array<int, array<int, array{code: string, normalised: string, units: int, point: string, course_id: ?int, status: string, candidates: array<int, int>}>> keyed by student id
     */
    protected function readOutstanding(array $rows, Collection $students, Collection $departmentCodes, array $balances, int $schoolId): array
    {
        $courses = [];
        $byCode = Course::query()->where('school_id', $schoolId)->with('eligibleDepartments:id')->get()
            ->groupBy(fn (Course $course): string => OpeningBalanceFailedCourse::normalise($course->code));

        foreach ($rows as $number => $row) {
            $matric = $row['matric number'] ?? '';
            $student = $this->student(self::OUTSTANDING, $number, $row, $students, $departmentCodes);

            if ($student === null) {
                continue;
            }

            if (! isset($balances[$student->id])) {
                $this->error(self::OUTSTANDING, $number, $matric, "{$student->name} has no valid row on the Balances sheet; an outstanding course needs the balance it is part of.");

                continue;
            }

            $code = trim($row['course code'] ?? '');
            $normalised = OpeningBalanceFailedCourse::normalise($code);
            $units = $this->whole($row['credit units'] ?? '', 'Credit units', self::OUTSTANDING, $number, $matric);
            $point = $this->decimal($row['grade point'] ?? '', 'Grade point', self::OUTSTANDING, $number, $matric);
            $scale = $balances[$student->id]['snapshot']->scale;

            if ($code === '') {
                $this->error(self::OUTSTANDING, $number, $matric, 'Course code is required.');
            }

            if ($units !== null && ($units < 1 || $units > 99)) {
                $this->error(self::OUTSTANDING, $number, $matric, 'Credit units must be from 1 to 99.');
                $units = null;
            }

            if ($point !== null && $point > $scale->maxGradePoint) {
                $this->error(self::OUTSTANDING, $number, $matric, 'Grade point can\'t be more than the maximum of '.Scaled::format($scale->maxGradePoint, Scaled::POINT).'.');
                $point = null;
            }

            if ($code === '' || $units === null || $point === null) {
                continue;
            }

            if (isset($courses[$student->id][$normalised])) {
                $this->error(self::OUTSTANDING, $number, $matric, "{$code} is listed twice for {$student->name}.");

                continue;
            }

            $failPoints = array_map(fn (GradeBand $band): int => $band->gradePoint, array_filter($scale->bands, fn (GradeBand $band): bool => ! $band->isPass));

            if (! in_array($point, $failPoints, true)) {
                $this->warning(self::OUTSTANDING, $number, $matric, "{$code}: grade point ".Scaled::format($point, Scaled::POINT).' is not the grade point of a fail grade. Only failed courses not yet passed belong on this sheet.');
            }

            $match = $this->match($normalised, $student, $byCode);

            match ($match['status']) {
                OpeningBalanceFailedCourse::NOT_FOUND => $this->warning(self::OUTSTANDING, $number, $matric, "{$code}: no Lumix course has this code. It still counts as outstanding; link it to a course later if one is the same.".($match['candidates'] !== [] ? ' Similar codes in the department: '.$this->codes($match['candidates'], $byCode).'.' : '')),
                OpeningBalanceFailedCourse::OTHER_DEPARTMENT => $this->warning(self::OUTSTANDING, $number, $matric, "{$code}: the only Lumix course with this code belongs to another department, so it was not linked. Link it by hand if it is the same course."),
                OpeningBalanceFailedCourse::AMBIGUOUS => $this->warning(self::OUTSTANDING, $number, $matric, "{$code}: more than one Lumix course has this code (".$this->codes($match['candidates'], $byCode).'), so it was not linked. Link the right one by hand.'),
                default => null,
            };

            if ($match['course'] !== null && $match['course']->credit_units !== $units) {
                $this->warning(self::OUTSTANDING, $number, $matric, "{$code}: {$units} unit(s) given, but the Lumix course has {$match['course']->credit_units}. The units given are kept.");
            }

            $courses[$student->id][$normalised] = [
                'code' => $code,
                'normalised' => $normalised,
                'units' => $units,
                'point' => Scaled::format($point, Scaled::POINT),
                'course_id' => $match['course']?->id,
                'status' => $match['status'],
                'candidates' => $match['candidates'],
            ];
        }

        foreach ($courses as $studentId => $list) {
            $balance = $balances[$studentId];
            $listed = array_sum(array_column($list, 'units'));

            if ($listed > $balance['ctcr'] - $balance['ctce']) {
                $this->error(self::OUTSTANDING, $balance['row'], $balance['student']->matric_number, "{$balance['student']->name}: the outstanding courses add up to {$listed} unit(s), more than CTCR − CTCE (".($balance['ctcr'] - $balance['ctce']).'). Failed units must already be inside CTCR and not inside CTCE.');
            }
        }

        return $courses;
    }

    /**
     * The one Lumix course a code means for this student, if it is certain.
     *
     * @param  Collection<string, Collection<int, Course>>  $byCode
     * @return array{course: ?Course, status: string, candidates: array<int, int>}
     */
    protected function match(string $normalised, Student $student, Collection $byCode): array
    {
        $candidates = $byCode->get($normalised, collect());
        $department = $student->department;

        $own = $candidates->filter(fn (Course $course): bool => $course->programme_type === $department?->programme_type
            && ($course->department_id === $department?->id
                || ($course->department_id === null && $course->eligibleDepartments->contains('id', $department?->id))));

        if ($own->count() === 1) {
            return ['course' => $own->first(), 'status' => OpeningBalanceFailedCourse::MATCHED, 'candidates' => []];
        }

        if ($candidates->count() === 1) {
            return ['course' => null, 'status' => OpeningBalanceFailedCourse::OTHER_DEPARTMENT, 'candidates' => [$candidates->first()->id]];
        }

        if ($candidates->count() > 1) {
            return ['course' => null, 'status' => OpeningBalanceFailedCourse::AMBIGUOUS, 'candidates' => $candidates->pluck('id')->all()];
        }

        // no course with this code: offer the department's courses with the same letters, never applied
        $prefix = preg_replace('/[^A-Z].*$/', '', $normalised) ?? '';
        $suggestions = $prefix === '' ? collect() : $byCode->flatten()->filter(fn (Course $course): bool => $course->department_id === $department?->id
            && str_starts_with(OpeningBalanceFailedCourse::normalise($course->code), $prefix));

        return ['course' => null, 'status' => OpeningBalanceFailedCourse::NOT_FOUND, 'candidates' => $suggestions->sortBy('code')->take(5)->pluck('id')->values()->all()];
    }

    /**
     * @param  array<int, array<string, mixed>>  $balances
     * @param  array<int, array<int, array<string, mixed>>>  $courses
     */
    protected function save(int $schoolId, User $user, string $path, string $originalName, ?string $reason, array $balances, array $courses): OpeningBalanceImport
    {
        $now = now();
        $import = OpeningBalanceImport::create([
            'school_id' => $schoolId,
            'file_name' => mb_substr($originalName, 0, 255),
            'file_hash' => hash_file('sha256', $path),
            'balances_count' => count($balances),
            'courses_count' => array_sum(array_map('count', $courses)),
            'warnings_count' => count($this->warnings),
            'reason' => filled($reason) ? trim((string) $reason) : null,
            'uploaded_by' => $user->id,
        ]);

        foreach ($balances as $studentId => $row) {
            $existing = $row['student']->openingBalance;
            $values = [
                'ctcr' => $row['ctcr'],
                'ctce' => $row['ctce'],
                'ctgp' => $row['ctgp'],
                'issued_cgpa' => $row['issued'],
                'computed_cgpa' => $row['computed'],
                'cgpa_matches' => $row['issued'] === null ? null : $row['issued'] === $row['computed'],
                'result_policy_version_id' => $row['snapshot']->versionId,
            ];

            if ($existing !== null) {
                $old = $this->snapshotOf($existing);
                $existing->failedCourses()->delete();
                $existing->update([...$values, 'opening_balance_import_id' => $import->id, 'mismatch_reviewed_by' => null, 'mismatch_reviewed_at' => null, 'mismatch_note' => null]);
                $balance = $existing;
            } else {
                $old = null;
                $balance = OpeningBalance::create([...$values, 'school_id' => $schoolId, 'student_id' => $studentId, 'opening_balance_import_id' => $import->id]);
            }

            foreach ($courses[$studentId] ?? [] as $course) {
                $balance->failedCourses()->create([
                    'school_id' => $schoolId,
                    'course_code' => $course['code'],
                    'normalised_code' => $course['normalised'],
                    'credit_units' => $course['units'],
                    'grade_point' => $course['point'],
                    'course_id' => $course['course_id'],
                    'match_status' => $course['status'],
                    'candidates' => $course['candidates'] === [] ? null : $course['candidates'],
                ]);
            }

            OpeningBalanceChange::create([
                'school_id' => $schoolId,
                'student_id' => $studentId,
                'opening_balance_id' => $balance->id,
                'opening_balance_import_id' => $import->id,
                'action' => $existing !== null ? 'replaced' : 'imported',
                'old_values' => $old,
                'new_values' => $this->snapshotOf($balance->refresh()),
                'reason' => $existing !== null ? trim((string) $reason) : null,
                'changed_by' => $user->name,
                'user_id' => $user->id,
                'changed_at' => $now,
            ]);
        }

        return $import;
    }

    /**
     * The balance as it stands, for the history.
     *
     * @return array<string, mixed>
     */
    protected function snapshotOf(OpeningBalance $balance): array
    {
        // decimals written the same way whatever the database returns ("90" or "90.00")
        $point = fn (mixed $value): ?string => $value === null ? null : Scaled::format(Scaled::parse((string) $value, Scaled::POINT), Scaled::POINT);

        return [
            'ctcr' => $balance->ctcr,
            'ctce' => $balance->ctce,
            'ctgp' => $point($balance->ctgp),
            'issued_cgpa' => $point($balance->issued_cgpa),
            'computed_cgpa' => $point($balance->computed_cgpa),
            'outstanding' => $balance->failedCourses()->get()->map(fn (OpeningBalanceFailedCourse $course): string => "{$course->course_code} ({$course->credit_units} units, {$point($course->grade_point)})")->all(),
        ];
    }

    /**
     * The student a row names: by matric number, narrowed by department code
     * when given (matric numbers are only unique within a department).
     *
     * @param  array<string, string>  $row
     * @param  Collection<int, Student>  $students
     * @param  Collection<string, Collection<int, Department>>  $departmentCodes
     */
    protected function student(string $sheet, int $number, array $row, Collection $students, Collection $departmentCodes): ?Student
    {
        $matric = trim($row['matric number'] ?? '');
        $departmentCode = mb_strtolower(trim($row['department code'] ?? ''));

        if ($matric === '') {
            $this->error($sheet, $number, '', 'Matric number is required.');

            return null;
        }

        $matches = $students->filter(fn (Student $student): bool => mb_strtolower(trim($student->matric_number)) === mb_strtolower($matric));

        if ($departmentCode !== '') {
            $departmentIds = $departmentCodes->get($departmentCode, collect())->pluck('id');

            if ($departmentIds->isEmpty()) {
                $this->error($sheet, $number, $matric, "No department has the code \"{$row['department code']}\".");

                return null;
            }

            $matches = $matches->filter(fn (Student $student): bool => $departmentIds->contains($student->department_id));
        }

        if ($matches->isEmpty()) {
            $this->error($sheet, $number, $matric, 'No student has this matric number'.($departmentCode !== '' ? ' in that department' : '').'.');

            return null;
        }

        if ($matches->count() > 1) {
            $this->error($sheet, $number, $matric, "{$matches->count()} students share this matric number; add the Department code to say which.");

            return null;
        }

        return $matches->first();
    }

    protected function whole(string $value, string $label, string $sheet, int $number, string $matric): ?int
    {
        if (! preg_match('/^\d+$/', trim($value))) {
            $this->error($sheet, $number, $matric, "{$label} must be a whole number (found \"{$value}\").");

            return null;
        }

        return (int) $value;
    }

    /**
     * A number of 0 or more with at most 2 decimals, at Scaled::POINT.
     */
    protected function decimal(string $value, string $label, string $sheet, int $number, string $matric): ?int
    {
        try {
            return Scaled::parse($value, Scaled::POINT);
        } catch (InvalidArgumentException) {
            $this->error($sheet, $number, $matric, "{$label} must be a number of 0 or more with at most 2 decimals (found \"{$value}\").");

            return null;
        }
    }

    /**
     * Spreadsheet cells as text: Excel keeps numbers as floats, so 90 comes
     * back as 90.0 and 2.5 as 2.5; written out plainly, without float noise.
     */
    protected function cell(mixed $value): string
    {
        if (is_float($value)) {
            return rtrim(rtrim(sprintf('%.4F', $value), '0'), '.');
        }

        return trim((string) $value);
    }

    /**
     * @param  array<int, int>  $ids
     * @param  Collection<string, Collection<int, Course>>  $byCode
     */
    protected function codes(array $ids, Collection $byCode): string
    {
        return $byCode->flatten()->whereIn('id', $ids)->map(fn (Course $course): string => $course->code.' ('.($course->department?->name ?? 'shared').')')->implode(', ');
    }

    protected function error(string $sheet, int $row, string $matric, string $message): void
    {
        $this->errors[] = ['sheet' => $sheet, 'row' => $row, 'matric' => $matric, 'message' => $message];
    }

    protected function warning(string $sheet, int $row, string $matric, string $message): void
    {
        $this->warnings[] = ['sheet' => $sheet, 'row' => $row, 'matric' => $matric, 'message' => $message];
    }

    /**
     * @return array{imported: bool, errors: array<int, array{sheet: string, row: int, matric: string, message: string}>, warnings: array<int, array{sheet: string, row: int, matric: string, message: string}>, import: ?OpeningBalanceImport}
     */
    protected function result(?OpeningBalanceImport $import): array
    {
        return ['imported' => $import !== null, 'errors' => $this->errors, 'warnings' => $this->warnings, 'import' => $import];
    }
}
