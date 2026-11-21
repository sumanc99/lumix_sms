<?php

namespace App\Actions\Results;

use App\Actions\Results\Engine\Attempt;
use App\Actions\Results\Engine\OutstandingCourses;
use App\Actions\Results\Engine\PolicySnapshot;
use App\Models\CourseResult;
use App\Models\OpeningBalance;
use App\Models\ResultCompilation;
use App\Models\SemesterResult;
use Illuminate\Support\Collection;

/**
 * Everything a batch's broadsheet shows, worked out once for the PDF and the
 * Excel file: the courses taken (one column each), and per student their
 * score and grade in each, the semester's and the cumulative figures, and
 * the courses still outstanding after this semester.
 */
class BuildBroadsheet
{
    /**
     * @return array{
     *     schoolName: string,
     *     logo: ?string,
     *     title: string,
     *     department: string,
     *     level: string,
     *     session: string,
     *     status: string,
     *     isFinal: bool,
     *     policy: string,
     *     courses: Collection<int, array{code: string, title: string, units: int}>,
     *     rows: Collection<int, array<string, mixed>>,
     *     summary: array{students: int, averageGpa: ?string, passedAll: int},
     *     printedOn: string
     * }
     */
    public function handle(ResultCompilation $batch): array
    {
        $batch->loadMissing(['academicSession', 'department.school', 'policyVersion.policy', 'policyVersion.gradingScheme']);
        $snapshot = PolicySnapshot::fromArray($batch->policy_snapshot);

        $results = SemesterResult::query()
            ->where('result_compilation_id', $batch->id)
            ->with(['student', 'courseResults'])
            ->get()
            ->sortBy(fn (SemesterResult $result): string => $result->student->matric_number)
            ->values();

        $courses = $results->flatMap->courseResults
            ->unique('course_code')
            ->sortBy('course_code')
            ->map(fn (CourseResult $course): array => ['code' => $course->course_code, 'title' => $course->course_title, 'units' => $course->credit_units])
            ->values();

        $rows = $results->map(fn (SemesterResult $result): array => [
            'name' => $result->student->name,
            'matric' => $result->student->matric_number,
            'grades' => $result->courseResults->mapWithKeys(fn (CourseResult $course): array => [$course->course_code => [
                'score' => $this->mark($course->rounded_score),
                'grade' => $course->grade,
                'pass' => $course->is_pass,
                'carryover' => $course->is_carryover,
            ]])->all(),
            'tcr' => $result->tcr,
            'tce' => $result->tce,
            'tcf' => $result->tcf,
            'tgp' => $this->point($result->tgp),
            'gpa' => $this->point($result->gpa),
            'ctcr' => $result->ctcr,
            'ctce' => $result->ctce,
            'ctgp' => $this->point($result->ctgp),
            'cgpa' => $this->point($result->cgpa),
            'standing' => $result->standing,
            'outstanding' => $this->outstanding($result, $snapshot),
            'restated' => $result->restatements()->exists(),
        ]);

        $gpas = $results->pluck('gpa')->filter(fn ($gpa): bool => $gpa !== null);

        return [
            'schoolName' => $batch->department->school->name,
            'logo' => $batch->department->school->logoDataUri(),
            'title' => 'Semester Result Broadsheet',
            'department' => $batch->department->labelWithProgramme(),
            'level' => $batch->level_code,
            'session' => $batch->academicSession->name,
            'status' => ResultCompilation::STATUSES[$batch->status] ?? $batch->status,
            'isFinal' => $batch->status === ResultCompilation::FINALIZED,
            'policy' => $batch->policyVersion->policy->scopeLabel()." policy v{$batch->policyVersion->version_number} · {$batch->policyVersion->gradingScheme->name}",
            'courses' => $courses,
            'rows' => $rows,
            'summary' => [
                'students' => $results->count(),
                'averageGpa' => $gpas->isEmpty() ? null : number_format($gpas->avg(fn ($gpa): float => (float) $gpa), 2),
                'passedAll' => $results->filter(fn (SemesterResult $result): bool => $result->tcf === 0)->count(),
            ],
            'printedOn' => now()->format('j F Y'),
        ];
    }

    public static function fileName(ResultCompilation $batch, string $extension, string $kind = 'broadsheet'): string
    {
        return str("{$kind} {$batch->department->name} {$batch->level_code} {$batch->academicSession->name}")->slug()->append(".{$extension}")->toString();
    }

    /**
     * Courses failed and not passed by the end of this semester (opening
     * balance included), by the policy the batch was compiled with.
     *
     * @return array<int, string>
     */
    protected function outstanding(SemesterResult $result, PolicySnapshot $snapshot): array
    {
        $attempts = CourseResult::query()
            ->where('student_id', $result->student_id)
            ->where('semester_order', '<=', $result->semester_order)
            ->get()
            ->map(fn (CourseResult $course): Attempt => $course->toAttempt())
            ->all();

        $opening = OpeningBalance::query()->where('student_id', $result->student_id)->with('failedCourses.course')->first()?->toEngine();

        return array_map(
            fn (Attempt $attempt): string => $attempt->code,
            (new OutstandingCourses)->of([...($opening?->failedCourses ?? []), ...$attempts], $snapshot->failedElectivesOutstanding),
        );
    }

    protected function point(mixed $value): ?string
    {
        return $value === null ? null : number_format((float) $value, 2);
    }

    /**
     * "72" or "39.5": marks as the school writes them.
     */
    protected function mark(mixed $value): string
    {
        $text = number_format((float) $value, 2, '.', '');

        return rtrim(rtrim($text, '0'), '.');
    }
}
