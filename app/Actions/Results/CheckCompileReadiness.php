<?php

namespace App\Actions\Results;

use App\Actions\Results\Engine\PolicySnapshot;
use App\Actions\Results\Engine\Scaled;
use App\Models\AcademicSession;
use App\Models\Assessment;
use App\Models\AssessmentResult;
use App\Models\CourseRegistration;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\ResultCompilation;
use App\Models\ResultPolicyVersion;
use App\Models\ScoreAdjustment;
use App\Models\ScoreAdjustmentBatch;
use App\Models\SemesterResult;
use App\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Whether one session's results for a department and level can be compiled,
 * and everything compiling needs. Blocks stop it: no academic year, no
 * progression path, no policy in force, no students, a course list still
 * awaiting review, a student already compiled in another batch, an
 * unreviewed opening-balance CGPA difference, a course with no assessments,
 * an assessment not finalized, assessments not adding up to the course
 * total, and (under the "incomplete" policy) a missing mark. Warnings don't:
 * students left out for having no approved courses, programme mismatches,
 * continuing students with no opening balance, and missing marks counted as
 * 0 under the "fail" policy.
 *
 * The batch is the department's active students currently on the level, and
 * when compiled again, the students already in it (who may have been promoted
 * since).
 */
class CheckCompileReadiness
{
    public function __construct(private readonly ResolveResultPolicy $policies) {}

    /**
     * @return array{
     *     blocks: array<int, string>,
     *     warnings: array<int, string>,
     *     version: ?ResultPolicyVersion,
     *     snapshot: ?PolicySnapshot,
     *     order: ?int,
     *     students: Collection<int, Student>,
     *     registrations: Collection<int, Collection<int, CourseRegistration>>,
     *     assessments: Collection<int, Collection<int, Assessment>>,
     *     marks: array<int, array<int, ?string>>,
     *     moderations: array<int, int>
     * }
     */
    public function handle(AcademicSession $session, Department $department, string $levelCode): array
    {
        $blocks = [];
        $warnings = [];
        $order = $session->semesterOrder();
        $version = null;
        $snapshot = null;

        if ($order === null) {
            $blocks[] = "The session \"{$session->name}\" has no academic year. Set one on the session first.";
        } else {
            $version = $this->policies->version($department->school_id, $department->programme_type, (string) $session->academic_year);
            $snapshot = $version === null ? null : $this->policies->freeze($version);

            if ($snapshot === null) {
                $blocks[] = 'No result policy is in force for '.(Department::PROGRAMME_TYPES[$department->programme_type] ?? 'this programme')." in {$session->academic_year}. Activate one under Result policies.";
            }

            if ($version !== null && ! $version->gradingScheme->isConfirmed()) {
                $blocks[] = "The grading scheme \"{$version->gradingScheme->name}\" was changed and hasn't been confirmed again. Confirm it under Grading schemes.";
            }

            if ($version !== null && ! $version->promotionRuleSet->isConfirmed()) {
                $blocks[] = "The promotion rules \"{$version->promotionRuleSet->name}\" were changed and haven't been confirmed again. Confirm them under Promotion rule sets.";
            }
        }

        if ($department->progression_path_id === null) {
            $blocks[] = "{$department->name} has no progression path. Give it one on the department page.";
        }

        // compiled again (e.g. reopened after promotions were applied), a batch keeps the students already in it
        $alreadyIn = SemesterResult::query()
            ->whereIn('result_compilation_id', ResultCompilation::query()
                ->where('academic_session_id', $session->id)
                ->where('department_id', $department->id)
                ->where('level_code', $levelCode)
                ->select('id'))
            ->select('student_id');

        $students = Student::query()
            ->where('school_id', $department->school_id)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->where('department_id', $department->id)->where('level', $levelCode)->where('academic_status', Student::ACTIVE))
                ->orWhereIn('id', $alreadyIn))
            ->with(['openingBalance', 'department.progressionPath'])
            ->orderBy('matric_number')
            ->get();

        if ($students->isEmpty()) {
            $blocks[] = "No active students of {$department->name} are on {$levelCode}.";
        }

        $awaitingReview = CourseRegistrationSubmission::query()
            ->where('academic_session_id', $session->id)
            ->whereIn('student_id', $students->modelKeys())
            ->where('status', CourseRegistrationSubmission::SUBMITTED)
            ->with('student')
            ->get();

        foreach ($awaitingReview as $submission) {
            $blocks[] = "{$submission->student->name} ({$submission->student->matric_number}): course list still awaiting review. Approve or reject it first.";
        }

        $registrations = CourseRegistration::query()
            ->where('academic_session_id', $session->id)
            ->whereIn('student_id', $students->modelKeys())
            ->where('status', 'approved')
            ->with('course.department')
            ->get()
            ->groupBy('student_id');

        foreach ($students as $student) {
            if (! $registrations->has($student->id)) {
                $warnings[] = "{$student->name} ({$student->matric_number}) has no approved courses this session and is left out.";
            }

            if ($student->openingBalance?->needsMismatchReview()) {
                $blocks[] = "{$student->name} ({$student->matric_number}): the school's CGPA on their opening balance differs and hasn't been reviewed.";
            }

            if ($student->hasProgrammeMismatch()) {
                $warnings[] = "{$student->name} ({$student->matric_number}): their level is set up for the other programme than their department.";
            }

            $firstLevel = $student->department?->progressionPath?->firstLevelCode();

            if ($order !== null && $firstLevel !== null && $student->level !== $firstLevel && $student->openingBalance === null
                && ! SemesterResult::query()->where('student_id', $student->id)->where('semester_order', '<', $order)->exists()) {
                $warnings[] = "{$student->name} ({$student->matric_number}) is past the first level but has no opening balance or earlier results: their CGPA will start from this semester.";
            }
        }

        $elsewhere = SemesterResult::query()
            ->where('academic_session_id', $session->id)
            ->whereIn('student_id', $registrations->keys())
            ->whereHas('compilation', fn ($query) => $query->where(fn ($other) => $other->where('department_id', '!=', $department->id)->orWhere('level_code', '!=', $levelCode)))
            ->with('student')
            ->get();

        foreach ($elsewhere as $result) {
            $blocks[] = "{$result->student->name} ({$result->student->matric_number}) already has results for this session in another batch ({$result->level_code}).";
        }

        $courseIds = $registrations->flatten()->pluck('course_id')->unique()->values();
        $assessments = Assessment::query()
            ->where('academic_session_id', $session->id)
            ->whereIn('course_id', $courseIds)
            ->orderBy('id')
            ->get()
            ->groupBy('course_id');

        $marks = [];

        foreach (AssessmentResult::query()->whereIn('assessment_id', $assessments->flatten()->pluck('id'))->whereIn('course_registration_id', $registrations->flatten()->pluck('id'))->get() as $mark) {
            $marks[$mark->course_registration_id][$mark->assessment_id] = $mark->score === null ? null : (string) $mark->score;
        }

        $pending = ScoreAdjustment::query()
            ->whereIn('course_registration_id', $registrations->flatten()->pluck('id'))
            ->whereHas('batch', fn ($query) => $query->where('status', ScoreAdjustmentBatch::PENDING))
            ->with('batch.course')
            ->get()
            ->groupBy('score_adjustment_batch_id');

        foreach ($pending as $items) {
            $batch = $items->first()->batch;
            $warnings[] = "{$batch->course->code}: a ".mb_strtolower(ScoreAdjustmentBatch::KINDS[$batch->kind]).' for '.$items->count().' student(s) is waiting for a decision and is not included.';
        }

        $moderations = [];

        foreach (ScoreAdjustment::query()
            ->whereIn('course_registration_id', $registrations->flatten()->pluck('id'))
            ->whereHas('batch', fn ($query) => $query->where('kind', ScoreAdjustmentBatch::MODERATION)->where('status', ScoreAdjustmentBatch::APPROVED))
            ->get() as $moderation) {
            $amount = Scaled::parse(ltrim((string) $moderation->delta, '-'), Scaled::SCORE);
            $moderations[$moderation->course_registration_id] = ($moderations[$moderation->course_registration_id] ?? 0) + (str_starts_with((string) $moderation->delta, '-') ? -$amount : $amount);
        }

        if ($snapshot !== null) {
            [$courseBlocks, $courseWarnings] = $this->courses($registrations, $assessments, $marks, $snapshot);
            array_push($blocks, ...$courseBlocks);
            array_push($warnings, ...$courseWarnings);
        }

        return [
            'blocks' => $blocks,
            'warnings' => $warnings,
            'version' => $version,
            'snapshot' => $snapshot,
            'order' => $order,
            'students' => $students,
            'registrations' => $registrations,
            'assessments' => $assessments,
            'marks' => $marks,
            'moderations' => $moderations,
        ];
    }

    /**
     * Each course taken: its assessments exist, are finalized and add up to
     * the course total; and every registered student has a mark for each.
     *
     * @param  Collection<int, Collection<int, CourseRegistration>>  $registrations
     * @param  Collection<int, Collection<int, Assessment>>  $assessments
     * @param  array<int, array<int, ?string>>  $marks
     * @return array{0: array<int, string>, 1: array<int, string>}
     */
    protected function courses(Collection $registrations, Collection $assessments, array $marks, PolicySnapshot $snapshot): array
    {
        $blocks = [];
        $warnings = [];
        $total = Scaled::format($snapshot->scale->courseTotal, Scaled::SCORE, 2);

        foreach ($registrations->flatten()->groupBy('course_id') as $courseId => $courseRegistrations) {
            $course = $courseRegistrations->first()->course;
            $courseAssessments = $assessments->get($courseId, collect());

            if ($courseAssessments->isEmpty()) {
                $blocks[] = "{$course->code}: no assessments. Create them and record the marks first.";

                continue;
            }

            foreach ($courseAssessments->where('status', '!=', Assessment::STATUS_FINALIZED) as $assessment) {
                $blocks[] = "{$course->code}: \"{$assessment->title}\" is not finalized.";
            }

            $sum = $courseAssessments->sum(fn (Assessment $assessment): int => Scaled::parse((string) $assessment->max_score, Scaled::SCORE));

            if ($sum !== $snapshot->scale->courseTotal) {
                $blocks[] = "{$course->code}: the assessments add up to ".Scaled::format($sum, Scaled::SCORE, 2)." marks, not the course total of {$total}. Nothing is scaled; fix it with \"Change maximum\", or \"Merge into…\" for two assessments that should be one, on the course's assessments (Staff panel → Courses → the course).";
            }

            $missing = [];

            foreach ($courseRegistrations as $registration) {
                foreach ($courseAssessments as $assessment) {
                    if (! array_key_exists($assessment->id, $marks[$registration->id] ?? [])) {
                        $missing[] = $registration;

                        break;
                    }
                }
            }

            if ($missing !== []) {
                $who = collect($missing)->take(5)->map(fn (CourseRegistration $registration): string => $registration->student->matric_number)->implode(', ').(count($missing) > 5 ? ' and '.(count($missing) - 5).' more' : '');

                $snapshot->missingScorePolicy === 'fail'
                    ? $warnings[] = "{$course->code}: ".count($missing)." student(s) have a missing mark, counted as 0: {$who}."
                    : $blocks[] = "{$course->code}: ".count($missing)." student(s) have a missing mark ({$who}). Record them (or mark the student absent) first.";
            }
        }

        return [$blocks, $warnings];
    }
}
