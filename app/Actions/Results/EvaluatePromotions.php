<?php

namespace App\Actions\Results;

use App\Actions\Results\Engine\Attempt;
use App\Actions\Results\Engine\OutstandingCourses;
use App\Actions\Results\Engine\PolicySnapshot;
use App\Actions\Results\Engine\PromotionEvaluator;
use App\Actions\Results\Engine\PromotionFacts;
use App\Actions\Results\Engine\PromotionRuleSnapshot;
use App\Actions\Results\Engine\Scaled;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseResult;
use App\Models\Department;
use App\Models\PromotionDecision;
use App\Models\ResultCompilation;
use App\Models\ResultPolicyVersion;
use App\Models\SemesterResult;
use App\Models\Student;
use App\Models\User;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Works out what the promotion rules recommend for every student of a
 * department and level at the end of an academic year, once every semester
 * of the year is finalized for them, with the rules frozen in the year's
 * results. A student's current decision is left alone when nothing it was
 * worked out from changed; otherwise it is superseded by a new
 * recommendation (kept as history, never edited). A decision already
 * applied is never undone: the new one says so and can't be applied again.
 */
class EvaluatePromotions
{
    /**
     * Whether every semester of the year is finalized for this department and
     * level, and the year's finalized batches in semester order.
     *
     * @return array{complete: bool, batches: Collection<int, ResultCompilation>, missing: array<int, string>}
     */
    public function yearStatus(Department $department, string $levelCode, string $academicYear): array
    {
        $sessions = AcademicSession::query()
            ->where('school_id', $department->school_id)
            ->where('academic_year', $academicYear)
            ->get();

        $batches = ResultCompilation::query()
            ->where('department_id', $department->id)
            ->where('level_code', $levelCode)
            ->whereIn('academic_session_id', $sessions->pluck('id'))
            ->where('status', '!=', ResultCompilation::DISCARDED)
            ->with('academicSession')
            ->orderBy('semester_order')
            ->get();

        $expected = max((int) ($department->progressionPath->semesters_per_year ?? 2), $sessions->count());
        $missing = [];

        foreach ($sessions->sortBy(fn (AcademicSession $session): int => $session->semesterOrder() ?? 0) as $session) {
            $batch = $batches->firstWhere('academic_session_id', $session->id);

            if ($batch === null) {
                $missing[] = "{$session->name}: not compiled";
            } elseif ($batch->status !== ResultCompilation::FINALIZED) {
                $missing[] = "{$session->name}: ".mb_strtolower(ResultCompilation::STATUSES[$batch->status] ?? $batch->status);
            }
        }

        if ($sessions->count() < $expected) {
            $missing[] = "only {$sessions->count()} of the year's {$expected} semesters exist";
        }

        return ['complete' => $missing === [], 'batches' => $batches, 'missing' => $missing];
    }

    /**
     * @return array{recommended: int, unchanged: int, superseded: int}
     *
     * @throws DomainException when a semester of the year isn't finalized
     */
    public function handle(Department $department, string $levelCode, string $academicYear, ?User $user = null): array
    {
        $year = $this->yearStatus($department, $levelCode, $academicYear);

        if (! $year['complete']) {
            throw new DomainException("Promotions for {$department->name} {$levelCode}, {$academicYear} are worked out once every semester of the year is finalized: ".implode('; ', $year['missing']).'.');
        }

        $last = $year['batches']->last();
        $snapshot = PolicySnapshot::fromArray($last->policy_snapshot);
        $studentIds = SemesterResult::query()->whereIn('result_compilation_id', $year['batches']->pluck('id'))->distinct()->pluck('student_id');
        $counts = ['recommended' => 0, 'unchanged' => 0, 'superseded' => 0];

        DB::transaction(function () use ($department, $levelCode, $academicYear, $user, $last, $snapshot, $studentIds, &$counts): void {
            foreach (Student::query()->whereKey($studentIds)->with('openingBalance.failedCourses')->orderBy('matric_number')->get() as $student) {
                $counts[$this->evaluateStudent($student, $department, $levelCode, $academicYear, $last->result_policy_version_id, $snapshot, $user)]++;
            }
        });

        Log::info('Promotions evaluated', ['school_id' => $department->school_id, 'department_id' => $department->id, 'level_code' => $levelCode, 'academic_year' => $academicYear, ...$counts]);

        return $counts;
    }

    /**
     * After a batch is finalized: its year's promotions, once the whole year
     * is finalized, and the later years already decided for its students,
     * whose figures may have been restated. Never stops the finalizing.
     */
    public function afterFinalizing(ResultCompilation $batch, User $user): void
    {
        $academicYear = (string) $batch->academicSession->academic_year;

        try {
            if ($this->yearStatus($batch->department, $batch->level_code, $academicYear)['complete']) {
                $this->handle($batch->department, $batch->level_code, $academicYear, $user);
            }

            $later = PromotionDecision::query()
                ->current()
                ->whereIn('student_id', $batch->semesterResults()->select('student_id'))
                ->where('academic_year', '>', $academicYear)
                ->with('department')
                ->get()
                ->unique(fn (PromotionDecision $decision): string => "{$decision->department_id}|{$decision->level_code}|{$decision->academic_year}");

            foreach ($later as $decision) {
                if ($this->yearStatus($decision->department, $decision->level_code, $decision->academic_year)['complete']) {
                    $this->handle($decision->department, $decision->level_code, $decision->academic_year, $user);
                }
            }
        } catch (DomainException $exception) {
            Log::warning('Promotions not evaluated after finalizing', ['result_compilation_id' => $batch->id, 'message' => $exception->getMessage()]);
        }
    }

    /**
     * @return 'recommended'|'unchanged'|'superseded'
     */
    protected function evaluateStudent(Student $student, Department $department, string $levelCode, string $academicYear, int $versionId, PolicySnapshot $snapshot, ?User $user): string
    {
        $isFinal = (bool) $department->progressionPath?->levels()->where('level_code', $levelCode)->value('is_final');
        $facts = $this->facts($student, $academicYear, $snapshot, $isFinal);
        $result = (new PromotionEvaluator)->evaluate($snapshot->promotionRules, $facts['engine']);

        $values = [
            'department_id' => $department->id,
            'level_code' => $levelCode,
            'is_final_level' => $isFinal,
            'result_policy_version_id' => $versionId,
            'recommended_outcome' => $result->outcome,
            'recommended_movement' => $result->movement,
            'recommended_status' => $result->setsAcademicStatus,
            'rule_number' => $result->ruleIndex + 1,
            'criteria_report' => $result->report,
            'facts' => $facts['stored'],
            'outcomes' => $this->outcomes($snapshot),
            'warnings' => $isFinal ? $this->missingCoreCourses($student, $department, $levelCode) : [],
        ];

        $current = PromotionDecision::query()->current()->where('student_id', $student->id)->where('academic_year', $academicYear)->lockForUpdate()->first();

        if ($current !== null && $this->sameAs($current, $values)) {
            return 'unchanged';
        }

        $current?->update(['is_current' => null, 'status' => PromotionDecision::SUPERSEDED, 'superseded_at' => now()]);

        PromotionDecision::create([
            ...$values,
            'school_id' => $student->school_id,
            'student_id' => $student->id,
            'academic_year' => $academicYear,
            'is_current' => true,
            'status' => PromotionDecision::RECOMMENDED,
            'evaluated_by' => $user?->id,
            'evaluated_at' => now(),
            'supersedes_id' => $current?->id,
        ]);

        return $current === null ? 'recommended' : 'superseded';
    }

    /**
     * What the rules are applied to, for the engine and as stored with the
     * decision: the CGPA at the end of the year, the year's units taken and
     * passed, what is still outstanding across the whole record (opening
     * balance included), and last year's decided outcome.
     *
     * @return array{engine: PromotionFacts, stored: array<string, mixed>}
     */
    protected function facts(Student $student, string $academicYear, PolicySnapshot $snapshot, bool $isFinal): array
    {
        $start = ResultPolicyVersion::startYear($academicYear);
        [$from, $to] = [$start * 10, $start * 10 + 9];

        $semesters = SemesterResult::query()->where('student_id', $student->id)->whereBetween('semester_order', [$from, $to])->orderBy('semester_order')->get();
        $results = CourseResult::query()->where('student_id', $student->id)->where('semester_order', '<=', $to)->get();
        $thisYear = $results->whereBetween('semester_order', [$from, $to]);

        $attempts = [
            ...($student->openingBalance?->toEngine()->failedCourses ?? []),
            ...$results->map(fn (CourseResult $result): Attempt => $result->toAttempt())->all(),
        ];
        $outstanding = (new OutstandingCourses)->of($attempts, $snapshot->failedElectivesOutstanding);
        $cgpa = $semesters->last()?->cgpa;

        $previousOutcome = PromotionDecision::query()
            ->current()
            ->where('student_id', $student->id)
            ->where('academic_year', ($start - 1).'/'.$start)
            ->whereIn('status', [PromotionDecision::APPROVED, PromotionDecision::APPLIED])
            ->first()
            ?->outcome();

        $engine = new PromotionFacts(
            cgpa: $cgpa === null ? null : Scaled::parse((string) $cgpa, Scaled::POINT),
            yearRegisteredUnits: (int) $thisYear->sum('credit_units'),
            yearEarnedUnits: (int) $thisYear->where('is_pass', true)->sum('credit_units'),
            outstandingCourses: count($outstanding),
            outstandingUnits: array_sum(array_map(fn (Attempt $attempt): int => $attempt->units, $outstanding)),
            passedCodes: array_values(array_map(fn (Attempt $attempt): string => $attempt->code, array_filter($attempts, fn (Attempt $attempt): bool => $attempt->isPass))),
            previousOutcome: $previousOutcome,
            isFinalLevel: $isFinal,
        );

        return [
            'engine' => $engine,
            'stored' => [
                'cgpa' => $cgpa === null ? null : Scaled::format($engine->cgpa, Scaled::POINT, 2),
                'year_registered_units' => $engine->yearRegisteredUnits,
                'year_earned_units' => $engine->yearEarnedUnits,
                'outstanding' => array_map(fn (Attempt $attempt): array => ['code' => $attempt->code, 'units' => $attempt->units, 'from_opening_balance' => $attempt->fromOpeningBalance], $outstanding),
                'outstanding_units' => $engine->outstandingUnits,
                'previous_outcome' => $previousOutcome,
                'semesters' => $semesters->count(),
            ],
        ];
    }

    /**
     * Where each outcome the rules have moves a student, from the first rule
     * giving it, so an override is applied the same way.
     *
     * @return array<string, array{level_movement: string, sets_academic_status: ?string}>
     */
    protected function outcomes(PolicySnapshot $snapshot): array
    {
        $outcomes = [];

        foreach ($snapshot->promotionRules as $rule) {
            /** @var PromotionRuleSnapshot $rule */
            $outcomes[$rule->outcome] ??= ['level_movement' => $rule->levelMovement, 'sets_academic_status' => $rule->setsAcademicStatus];
        }

        return $outcomes;
    }

    /**
     * Core (non-elective) courses of the student's department for the levels
     * of their path from where they entered (the first level when not
     * recorded) up to this one, that are nowhere on their record, an
     * equivalent course counting. A warning only.
     *
     * @return array<int, string>
     */
    protected function missingCoreCourses(Student $student, Department $department, string $levelCode): array
    {
        $levels = $department->progressionPath?->levelCodes() ?? [];
        $from = array_search($student->entry_level_code ?: ($levels[0] ?? null), $levels, true);
        $to = array_search($levelCode, $levels, true);

        if ($from === false || $to === false || $from > $to) {
            return [];
        }

        $levels = array_slice($levels, (int) $from, (int) $to - (int) $from + 1);
        $onRecord = CourseResult::query()->where('student_id', $student->id)->pluck('repeat_key')
            ->merge($student->openingBalance?->failedCourses->map(fn ($course): string => $course->toAttempt()->key) ?? [])
            ->unique()
            ->all();

        $warnings = Course::query()
            ->where('department_id', $department->id)
            ->where('is_elective', false)
            ->whereIn('level_code', $levels)
            ->orderBy('level_code')
            ->orderBy('code')
            ->get()
            ->reject(fn (Course $course): bool => in_array($course->repeatKey(), $onRecord, true))
            ->map(fn (Course $course): string => "No record of core course {$course->code} ({$course->level_code}) from this student's path.")
            ->values()
            ->all();

        if ($warnings !== [] && $student->openingBalance !== null) {
            $warnings[] = 'The student has an opening balance: courses taken before Lumix are not on their record.';
        }

        return $warnings;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    protected function sameAs(PromotionDecision $decision, array $values): bool
    {
        foreach ($values as $key => $value) {
            if ($decision->{$key} != $value) {
                return false;
            }
        }

        return true;
    }
}
