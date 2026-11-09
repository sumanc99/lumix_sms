<?php

namespace App\Actions\Results;

use App\Actions\Results\Engine\ClassificationResolver;
use App\Actions\Results\Engine\PolicySnapshot;
use App\Actions\Results\Engine\Scaled;
use App\Models\CourseResult;
use App\Models\Department;
use App\Models\PromotionDecision;
use App\Models\PromotionRule;
use App\Models\ResultCompilation;
use App\Models\ResultPolicyVersion;
use DomainException;
use Illuminate\Support\Collection;

/**
 * What the promotion reports of a department and level for one academic
 * year show, worked out once for the PDF and the Excel file, from the year's
 * current promotion decisions:
 *  - the promotion list: every student grouped by outcome (decided, or
 *    recommended until decided), with what happens to them, their CGPA and,
 *    for those graduating, the class it falls in;
 *  - the failed and outstanding courses list: per student, the courses failed
 *    this year and those still outstanding on their whole record, and per
 *    course, how many students still owe it.
 * Provisional while any decision isn't approved or applied.
 */
class BuildPromotionReports
{
    /**
     * @return array{
     *     schoolName: string,
     *     logo: ?string,
     *     title: string,
     *     department: string,
     *     level: string,
     *     year: string,
     *     isFinal: bool,
     *     undecided: int,
     *     policy: string,
     *     groups: Collection<int, array{outcome: string, label: string, rows: Collection<int, array<string, mixed>>}>,
     *     summary: array{students: int, outcomes: array<string, int>, classes: array<string, int>},
     *     printedOn: string
     * }
     */
    public function promotionList(Department $department, string $levelCode, string $academicYear): array
    {
        $decisions = $this->decisions($department, $levelCode, $academicYear);
        $snapshot = $this->snapshot($department, $levelCode, $academicYear);
        $resolver = new ClassificationResolver;

        $rows = $decisions->map(function (PromotionDecision $decision) use ($snapshot, $resolver): array {
            $cgpa = $decision->facts['cgpa'];
            $graduates = $decision->movement() === 'graduate';

            return [
                'outcome' => $decision->outcome(),
                'matric' => $decision->student->matric_number,
                'name' => $decision->student->name,
                'cgpa' => $cgpa,
                'class' => $graduates && $snapshot !== null && $cgpa !== null ? $resolver->resolve($snapshot->classes, Scaled::parse((string) $cgpa, Scaled::POINT))?->label : null,
                'effect' => PromotionDecision::MOVEMENTS[$decision->movement()] ?? $decision->movement(),
                'status' => PromotionDecision::STATUSES[$decision->status] ?? $decision->status,
                'outstanding' => array_map(fn (array $course): string => $course['code'], $decision->facts['outstanding']),
                'note' => $decision->isOverridden() ? 'Recommended '.mb_strtolower(PromotionRule::OUTCOMES[$decision->recommended_outcome] ?? $decision->recommended_outcome).": {$decision->override_reason}" : null,
            ];
        });

        $order = array_keys(PromotionRule::OUTCOMES);
        $groups = $rows->groupBy('outcome')
            ->sortBy(fn (Collection $group, string $outcome): int|false => array_search($outcome, $order, true))
            ->map(fn (Collection $group, string $outcome): array => ['outcome' => $outcome, 'label' => PromotionRule::OUTCOMES[$outcome] ?? $outcome, 'rows' => $group->values()])
            ->values();

        return [
            ...$this->heading($department, $levelCode, $academicYear, $decisions, 'Promotion list'),
            'groups' => $groups,
            'summary' => [
                'students' => $rows->count(),
                'outcomes' => $groups->mapWithKeys(fn (array $group): array => [$group['label'] => $group['rows']->count()])->all(),
                'classes' => $rows->whereNotNull('class')->countBy('class')->all(),
            ],
        ];
    }

    /**
     * @return array{
     *     schoolName: string,
     *     logo: ?string,
     *     title: string,
     *     department: string,
     *     level: string,
     *     year: string,
     *     isFinal: bool,
     *     undecided: int,
     *     policy: string,
     *     rows: Collection<int, array{matric: string, name: string, failed: array<int, string>, outstanding: array<int, string>, outstandingUnits: int}>,
     *     courses: Collection<int, array{code: string, units: int, students: int, beforeLumix: int}>,
     *     printedOn: string
     * }
     */
    public function outstandingList(Department $department, string $levelCode, string $academicYear): array
    {
        $decisions = $this->decisions($department, $levelCode, $academicYear);
        $start = ResultPolicyVersion::startYear($academicYear);

        $failed = CourseResult::query()
            ->whereIn('student_id', $decisions->pluck('student_id'))
            ->whereBetween('semester_order', [$start * 10, $start * 10 + 9])
            ->where('is_pass', false)
            ->orderBy('semester_order')
            ->orderBy('course_code')
            ->get()
            ->groupBy('student_id');

        $rows = $decisions->map(fn (PromotionDecision $decision): array => [
            'matric' => $decision->student->matric_number,
            'name' => $decision->student->name,
            'failed' => ($failed[$decision->student_id] ?? collect())->map(fn (CourseResult $result): string => "{$result->course_code} ({$result->grade})")->all(),
            'outstanding' => array_map(fn (array $course): string => "{$course['code']} ({$course['units']} u)".($course['from_opening_balance'] ? '†' : ''), $decision->facts['outstanding']),
            'outstandingUnits' => (int) $decision->facts['outstanding_units'],
        ]);

        $courses = $decisions->flatMap(fn (PromotionDecision $decision): array => $decision->facts['outstanding'])
            ->groupBy('code')
            ->map(fn (Collection $owed, string $code): array => [
                'code' => $code,
                'units' => (int) $owed->first()['units'],
                'students' => $owed->count(),
                'beforeLumix' => $owed->where('from_opening_balance', true)->count(),
            ])
            ->sortBy([['students', 'desc'], ['code', 'asc']])
            ->values();

        return [
            ...$this->heading($department, $levelCode, $academicYear, $decisions, 'Failed and outstanding courses'),
            'rows' => $rows->filter(fn (array $row): bool => $row['failed'] !== [] || $row['outstanding'] !== [])->values(),
            'courses' => $courses,
        ];
    }

    public static function fileName(string $report, Department $department, string $levelCode, string $academicYear, string $extension): string
    {
        return str("{$report} {$department->name} {$levelCode} {$academicYear}")->slug()->append(".{$extension}")->toString();
    }

    /**
     * @return Collection<int, PromotionDecision>
     *
     * @throws DomainException when the year's promotions haven't been worked out
     */
    protected function decisions(Department $department, string $levelCode, string $academicYear): Collection
    {
        $decisions = PromotionDecision::query()
            ->current()
            ->where('department_id', $department->id)
            ->where('level_code', $levelCode)
            ->where('academic_year', $academicYear)
            ->with(['student', 'policyVersion.policy'])
            ->get()
            ->sortBy(fn (PromotionDecision $decision): string => $decision->student->matric_number)
            ->values();

        if ($decisions->isEmpty()) {
            throw new DomainException("No promotions have been worked out for {$department->name} {$levelCode}, {$academicYear}. They are worked out once every semester of the year is finalized.");
        }

        return $decisions;
    }

    /**
     * The rules the year's results were compiled with, for the classes.
     */
    protected function snapshot(Department $department, string $levelCode, string $academicYear): ?PolicySnapshot
    {
        $batch = app(EvaluatePromotions::class)->yearStatus($department, $levelCode, $academicYear)['batches']->last();

        return $batch instanceof ResultCompilation ? PolicySnapshot::fromArray($batch->policy_snapshot) : null;
    }

    /**
     * @param  Collection<int, PromotionDecision>  $decisions
     * @return array{schoolName: string, logo: ?string, title: string, department: string, level: string, year: string, isFinal: bool, undecided: int, policy: string, printedOn: string}
     */
    protected function heading(Department $department, string $levelCode, string $academicYear, Collection $decisions, string $title): array
    {
        $department->loadMissing('school');
        $undecided = $decisions->whereNotIn('status', [PromotionDecision::APPROVED, PromotionDecision::APPLIED])->count();
        $version = $decisions->first()->policyVersion;

        return [
            'schoolName' => $department->school->name,
            'logo' => $department->school->logoDataUri(),
            'title' => $title,
            'department' => $department->labelWithProgramme(),
            'level' => $levelCode,
            'year' => $academicYear,
            'isFinal' => $undecided === 0,
            'undecided' => $undecided,
            'policy' => $version->policy->scopeLabel()." policy v{$version->version_number}",
            'printedOn' => now()->format('j F Y'),
        ];
    }
}
