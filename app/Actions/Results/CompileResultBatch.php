<?php

namespace App\Actions\Results;

use App\Actions\Results\Engine\Attempt;
use App\Actions\Results\Engine\ClassificationResolver;
use App\Actions\Results\Engine\CumulativeCalculator;
use App\Actions\Results\Engine\GpaCalculator;
use App\Actions\Results\Engine\GradeCalculator;
use App\Actions\Results\Engine\PolicySnapshot;
use App\Actions\Results\Engine\Scaled;
use App\Models\AcademicSession;
use App\Models\Assessment;
use App\Models\CourseRegistration;
use App\Models\CourseResult;
use App\Models\Department;
use App\Models\ResultCompilation;
use App\Models\ResultCompilationEvent;
use App\Models\Student;
use App\Models\User;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Compiles one session's results for a department and level: checks it is
 * ready (CheckCompileReadiness), then, with the policy in force frozen into
 * the batch, works out every student's course grades, the semester's totals
 * and GPA, and the cumulative totals and CGPA from their opening balance and
 * every earlier semester up to this one. A batch still only compiled (or
 * reopened) can be compiled again, which replaces its results.
 */
class CompileResultBatch
{
    public function __construct(
        private readonly CheckCompileReadiness $readiness,
        private readonly RestateCumulativeResults $restate,
    ) {}

    /**
     * @throws ResultsNotReady listing what stops it
     * @throws DomainException when the batch has moved on from being compiled
     */
    public function handle(AcademicSession $session, Department $department, string $levelCode, User $user): ResultCompilation
    {
        $ready = $this->readiness->handle($session, $department, $levelCode);

        if ($ready['blocks'] !== []) {
            throw new ResultsNotReady($ready['blocks']);
        }

        return DB::transaction(function () use ($session, $department, $levelCode, $user, $ready): ResultCompilation {
            $batch = ResultCompilation::query()
                ->where('academic_session_id', $session->id)
                ->where('department_id', $department->id)
                ->where('level_code', $levelCode)
                ->lockForUpdate()
                ->first();

            if ($batch !== null && ! $batch->canBeRecompiled()) {
                throw new DomainException('These results have been '.mb_strtolower(ResultCompilation::STATUSES[$batch->status]).', so they can\'t be compiled again. Reopen them first.');
            }

            /** @var PolicySnapshot $snapshot */
            $snapshot = $ready['snapshot'];
            $again = $batch !== null;

            $batch ??= new ResultCompilation([
                'school_id' => $department->school_id,
                'academic_session_id' => $session->id,
                'department_id' => $department->id,
                'level_code' => $levelCode,
            ]);

            $batch->fill([
                'semester_order' => $ready['order'],
                'result_policy_version_id' => $snapshot->versionId,
                'policy_snapshot' => $snapshot->toArray(),
                'policy_hash' => $snapshot->hash(),
                'status' => ResultCompilation::COMPILED,
                'is_stale' => false,
                'compiled_by' => $user->id,
                'compiled_at' => now(),
            ])->save();

            $batch->semesterResults()->get()->each->delete();

            $students = 0;
            $restated = 0;
            $note = "{$department->name} {$levelCode}, {$session->name} compiled again";

            foreach ($ready['students'] as $student) {
                $registrations = $ready['registrations']->get($student->id);

                if ($registrations === null) {
                    continue;
                }

                $this->compileStudent($batch, $student, $registrations, $ready['assessments'], $ready['marks'], $ready['moderations'], $snapshot, (int) $ready['order']);
                $students++;

                // later semesters built on this one: their cumulative figures follow
                $restated += $this->restate->forStudent($student->id, (int) $ready['order'], 'recompiled', $user, $note, $batch->id);
            }

            ResultCompilationEvent::create([
                'result_compilation_id' => $batch->id,
                'event' => $again ? 'recompiled' : 'compiled',
                'by' => $user->name,
                'user_id' => $user->id,
                'data' => ['students' => $students, 'later_semesters_restated' => $restated, 'policy_version_id' => $snapshot->versionId, 'policy_hash' => $snapshot->hash(), 'warnings' => $ready['warnings']],
                'happened_at' => now(),
            ]);

            Log::info('Results compiled', ['school_id' => $batch->school_id, 'result_compilation_id' => $batch->id, 'students' => $students, 'user_id' => $user->id]);

            return $batch->refresh();
        });
    }

    /**
     * @param  Collection<int, CourseRegistration>  $registrations
     * @param  Collection<int, Collection<int, Assessment>>  $assessments
     * @param  array<int, array<int, ?string>>  $marks
     * @param  array<int, int>  $moderations  approved moderations by registration, at Scaled::SCORE
     */
    protected function compileStudent(ResultCompilation $batch, Student $student, Collection $registrations, Collection $assessments, array $marks, array $moderations, PolicySnapshot $snapshot, int $order): void
    {
        $grader = new GradeCalculator($snapshot->scale);
        $graded = [];

        foreach ($registrations as $registration) {
            $total = 0;
            $missing = 0;

            foreach ($assessments->get($registration->course_id, collect()) as $assessment) {
                if (! array_key_exists($assessment->id, $marks[$registration->id] ?? [])) {
                    // only reached under the "fail" policy: readiness blocks it otherwise
                    $missing++;

                    continue;
                }

                // a mark recorded as absent counts as 0
                $total += Scaled::parse($marks[$registration->id][$assessment->id] ?? '0', Scaled::SCORE);
            }

            // approved moderations go on the course total, not the marks; approving checks it stays within 0..total
            $moderation = $moderations[$registration->id] ?? 0;
            $total += $moderation;

            if ($total < 0 || $total > $snapshot->scale->courseTotal) {
                throw new DomainException("{$student->matric_number} {$registration->course->code}: with its moderation the course total would be ".Scaled::format($total, Scaled::SCORE, 2).'. Nothing is clamped: correct the moderation or the marks first.');
            }

            $grade = $grader->grade(Scaled::format($total, Scaled::SCORE));
            $course = $registration->course;
            $repeatKey = $course->repeatKey();

            $graded[] = [
                'attempt' => Attempt::graded($repeatKey, $course->code, $course->credit_units, $grade, $order, $course->is_elective),
                'row' => [
                    'school_id' => $batch->school_id,
                    'course_registration_id' => $registration->id,
                    'student_id' => $student->id,
                    'course_id' => $course->id,
                    'semester_order' => $order,
                    'repeat_key' => $repeatKey,
                    'course_code' => $course->code,
                    'course_title' => $course->title,
                    'department_name' => $course->department?->name,
                    'course_level_code' => $course->level_code,
                    'is_elective' => $course->is_elective,
                    'is_carryover' => (bool) $registration->is_carryover,
                    'credit_units' => $course->credit_units,
                    'total_score' => Scaled::format($total, Scaled::SCORE, 2),
                    'moderation' => ($moderation < 0 ? '-' : '').Scaled::format(abs($moderation), Scaled::SCORE, 2),
                    'rounded_score' => Scaled::format($grade->roundedScore, Scaled::SCORE, 2),
                    'grade' => $grade->band->label,
                    'grade_point' => Scaled::format($grade->band->gradePoint, Scaled::POINT),
                    'is_pass' => $grade->band->isPass,
                    'missing_marks' => $missing,
                ],
            ];
        }

        $current = array_column($graded, 'attempt');
        $earlier = CourseResult::query()
            ->where('student_id', $student->id)
            ->where('semester_order', '<', $order)
            ->orderBy('semester_order')
            ->orderBy('id')
            ->get()
            ->map(fn (CourseResult $result): Attempt => $result->toAttempt())
            ->all();

        $semester = (new GpaCalculator($snapshot->scale))->semester($current);
        $cumulative = (new CumulativeCalculator($snapshot->scale))->totals($student->openingBalance?->toEngine(), [...$earlier, ...$current], $snapshot->repeatPolicy);
        $point = fn (?int $value): ?string => $value === null ? null : Scaled::format($value, Scaled::POINT);

        $result = $batch->semesterResults()->create([
            'school_id' => $batch->school_id,
            'student_id' => $student->id,
            'academic_session_id' => $batch->academic_session_id,
            'semester_order' => $order,
            'level_code' => $batch->level_code,
            'tcr' => $semester->registeredUnits,
            'tce' => $semester->earnedUnits,
            'tcf' => $semester->failedUnits(),
            'tgp' => $point($semester->gradePoints),
            'gpa' => $point($semester->gpa),
            'ctcr' => $cumulative->registeredUnits,
            'ctce' => $cumulative->earnedUnits,
            'ctgp' => $point($cumulative->gradePoints),
            'cgpa' => $point($cumulative->gpa),
            'standing' => $cumulative->gpa === null ? null : (new ClassificationResolver)->resolve($snapshot->classes, $cumulative->gpa, 'standing')?->label,
            'is_incomplete' => false,
        ]);

        foreach (array_column($graded, 'row') as $row) {
            $result->courseResults()->create($row);
        }
    }
}
