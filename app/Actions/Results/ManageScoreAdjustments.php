<?php

namespace App\Actions\Results;

use App\Actions\Results\Engine\GradeBand;
use App\Actions\Results\Engine\GradeCalculator;
use App\Actions\Results\Engine\PolicySnapshot;
use App\Actions\Results\Engine\Scaled;
use App\Models\AcademicSession;
use App\Models\Assessment;
use App\Models\AssessmentResult;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\CourseResult;
use App\Models\ResultCompilation;
use App\Models\ResultCompilationEvent;
use App\Models\SchoolResultSetting;
use App\Models\ScoreAdjustment;
use App\Models\ScoreAdjustmentBatch;
use App\Models\User;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Score adjustments: requesting a correction (one mark) or a moderation
 * (marks added to or taken from course totals, within the policy's largest
 * moderation and never past 0 or the course total: refused, never clamped),
 * and approving or rejecting it. An adjustment that turns a fail into a pass
 * needs a second person to approve it, unless the school lets one person do
 * it (then with a reason and a confirmation, and marked self-approved).
 * Approving is refused while the results it would change are finalized
 * (reopen them first), checks everything again, applies corrections to the
 * marks, and marks compiled results it changes out of date. Moderations are
 * applied when results are compiled. Nothing is ever applied on its own to
 * reach a pass mark. Adding marks to everyone on a course moderates only the
 * students failing it; the Admin can ask for a moderation and approve it in
 * one step, without the self-approval setting.
 */
class ManageScoreAdjustments
{
    public function __construct(private readonly ResolveResultPolicy $policies) {}

    /**
     * @throws DomainException saying what is wrong
     */
    public function requestCorrection(CourseRegistration $registration, Assessment $assessment, string|int|float $newScore, string $reason, User $user): ScoreAdjustmentBatch
    {
        $this->needReason($reason);

        return $this->create($registration->course, $registration->academicSession, ScoreAdjustmentBatch::CORRECTION, $reason, $user, [
            $this->correctionItem($registration, $assessment, $newScore),
        ]);
    }

    /**
     * What a correction would do, before asking for it: the mark, course
     * total and grade now and after, and how far a failing total still is
     * from passing (shown only).
     *
     * @return array{original_score: ?string, new_score: string, original_total: string, new_total: string, original_grade: string, new_grade: string, crosses_pass_threshold: bool, gap_to_pass: ?string}
     *
     * @throws DomainException saying what is wrong
     */
    public function previewCorrection(CourseRegistration $registration, Assessment $assessment, string|int|float $newScore): array
    {
        $item = $this->correctionItem($registration, $assessment, $newScore);

        return [
            'original_score' => $item['original_score'],
            'new_score' => $item['new_score'],
            'original_total' => $item['original_total'],
            'new_total' => $item['new_total'],
            'original_grade' => $item['original_grade'],
            'new_grade' => $item['new_grade'],
            'crosses_pass_threshold' => $item['crosses_pass_threshold'],
            'gap_to_pass' => $this->gapToPassFor($registration, $item['new_total']),
        ];
    }

    /**
     * @param  string|int|float  $delta  marks to add (negative to take away), at most 2 decimals
     * @param  array<int, int>|null  $registrationIds  only these students; null for everyone approved for the course this session (when adding marks, only those failing it)
     *
     * @throws DomainException saying what is wrong
     */
    public function requestModeration(Course $course, AcademicSession $session, string|int|float $delta, ?array $registrationIds, string $reason, User $user): ScoreAdjustmentBatch
    {
        $this->needReason($reason);
        $moderation = $this->moderationItems($course, $session, $delta, $registrationIds);

        if ($moderation['problems'] !== []) {
            throw new DomainException('The moderation was not requested; nothing is clamped: '.implode(' ', $moderation['problems']));
        }

        return $this->create($course, $session, ScoreAdjustmentBatch::MODERATION, $reason, $user, $moderation['items']);
    }

    /**
     * What a moderation would do, before asking for it: each student's
     * course total and grade now and after, and the students it can't be
     * applied to (it is then refused as a whole).
     *
     * @param  array<int, int>|null  $registrationIds  only these students; null for everyone approved for the course this session (when adding marks, only those failing it)
     * @return array{largest: string, items: array<int, array{student: string, original_total: string, new_total: string, original_grade: string, new_grade: string, crosses_pass_threshold: bool}>, problems: array<int, string>}
     *
     * @throws DomainException when it can't be worked out at all
     */
    public function previewModeration(Course $course, AcademicSession $session, string|int|float $delta, ?array $registrationIds): array
    {
        $moderation = $this->moderationItems($course, $session, $delta, $registrationIds);

        return [
            'largest' => Scaled::format($this->policy($course, $session)->maxModerationDelta, Scaled::SCORE, 2),
            'items' => array_map(fn (array $item): array => [
                'student' => $item['student'],
                'original_total' => $item['original_total'],
                'new_total' => $item['new_total'],
                'original_grade' => $item['original_grade'],
                'new_grade' => $item['new_grade'],
                'crosses_pass_threshold' => $item['crosses_pass_threshold'],
            ], $moderation['items']),
            'problems' => $moderation['problems'],
        ];
    }

    /**
     * The Admin asking for a moderation and approving it in one step, each
     * recorded as usual. When it turns a fail into a pass it is approved
     * whatever the school's self-approval setting, and listed as
     * self-approved with the moderation's reason. When it can't be approved
     * (e.g. results it changes are finalized), nothing is kept.
     *
     * @param  array<int, int>|null  $registrationIds  as for requestModeration()
     *
     * @throws DomainException saying what is wrong
     */
    public function moderateAndApprove(Course $course, AcademicSession $session, string|int|float $delta, ?array $registrationIds, string $reason, User $user): ScoreAdjustmentBatch
    {
        if (! $user->isAdmin()) {
            throw new DomainException('Only the Admin can ask for and approve a moderation in one step.');
        }

        return DB::transaction(function () use ($course, $session, $delta, $registrationIds, $reason, $user): ScoreAdjustmentBatch {
            $batch = $this->requestModeration($course, $session, $delta, $registrationIds, $reason, $user);
            $this->decide($batch, $user, null, $reason, true, adminOneStep: true);

            return $batch->refresh();
        });
    }

    /**
     * Whether this person approving would need the school's self-approval
     * setting: it turns a fail into a pass, and they asked for it.
     */
    public function needsSecondPerson(ScoreAdjustmentBatch $batch, User $user): bool
    {
        return $batch->crosses_pass_threshold && $batch->requested_by === $user->id;
    }

    public function selfApprovalAllowed(ScoreAdjustmentBatch $batch): bool
    {
        return SchoolResultSetting::forSchool($batch->school_id)->allow_self_approved_fail_to_pass;
    }

    /**
     * @throws DomainException saying why it can't be approved
     */
    public function approve(ScoreAdjustmentBatch $batch, User $user, ?string $note = null, ?string $selfApprovalReason = null, bool $confirmed = false): void
    {
        $this->decide($batch, $user, $note, $selfApprovalReason, $confirmed, adminOneStep: false);
    }

    /**
     * Approves the batch; in the Admin's one step (moderateAndApprove()) an
     * own fail → pass change doesn't need the school's self-approval setting.
     *
     * @throws DomainException saying why it can't be approved
     */
    protected function decide(ScoreAdjustmentBatch $batch, User $user, ?string $note, ?string $selfApprovalReason, bool $confirmed, bool $adminOneStep): void
    {
        $this->ensureCanDecide($batch, $user);

        DB::transaction(function () use ($batch, $user, $note, $selfApprovalReason, $confirmed, $adminOneStep): void {
            $batch = ScoreAdjustmentBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();

            if (! $batch->isPending()) {
                throw new DomainException('This adjustment has already been '.mb_strtolower(ScoreAdjustmentBatch::STATUSES[$batch->status]).'.');
            }

            $items = $batch->items()->with(['registration.course', 'registration.academicSession', 'registration.student', 'assessment'])->get();
            $compiled = $this->compiledBatches($items);
            $finalized = $compiled->where('status', ResultCompilation::FINALIZED);

            if ($finalized->isNotEmpty()) {
                throw new DomainException('Results it would change are finalized ('.$finalized->map(fn (ResultCompilation $results): string => "{$results->department->name} {$results->level_code}, {$results->academicSession->name}")->implode('; ').'). Reopen them first.');
            }

            $this->recheck($batch, $items);
            $batch->refresh();

            $self = false;

            if ($this->needsSecondPerson($batch, $user)) {
                if (! $adminOneStep && ! $this->selfApprovalAllowed($batch)) {
                    throw new DomainException('This turns a fail into a pass, and you asked for it: another person has to approve it.');
                }

                if (trim((string) $selfApprovalReason) === '' || ! $confirmed) {
                    throw new DomainException('This turns a fail into a pass and you asked for it yourself: give a reason and confirm to approve it on your own.');
                }

                $self = true;
            }

            if ($batch->kind === ScoreAdjustmentBatch::CORRECTION) {
                $items->each(fn (ScoreAdjustment $item) => AssessmentResult::applyCorrection($item->fresh(['registration', 'assessment']), $user));
            }

            $batch->update([
                'status' => ScoreAdjustmentBatch::APPROVED,
                'self_approved' => $self,
                'self_approval_reason' => $self ? trim((string) $selfApprovalReason) : null,
                'decided_by' => $user->id,
                'decided_at' => now(),
                'decision_note' => filled($note) ? trim((string) $note) : null,
            ]);

            foreach ($compiled as $results) {
                $results->update(['is_stale' => true]);
                ResultCompilationEvent::create([
                    'result_compilation_id' => $results->id,
                    'event' => 'marked_stale',
                    'by' => $user->name,
                    'user_id' => $user->id,
                    'note' => ScoreAdjustmentBatch::KINDS[$batch->kind]." of {$batch->course->code} approved.",
                    'happened_at' => now(),
                ]);
            }

            Log::info('Score adjustment approved', ['school_id' => $batch->school_id, 'score_adjustment_batch_id' => $batch->id, 'self_approved' => $self, 'user_id' => $user->id]);
        });
    }

    /**
     * @throws DomainException when it is already decided, or without a note
     */
    public function reject(ScoreAdjustmentBatch $batch, string $note, User $user): void
    {
        $this->ensureCanDecide($batch, $user);
        $this->needReason($note, 'Say why it is rejected.');

        $updated = ScoreAdjustmentBatch::query()->whereKey($batch->id)->where('status', ScoreAdjustmentBatch::PENDING)->update([
            'status' => ScoreAdjustmentBatch::REJECTED,
            'decided_by' => $user->id,
            'decided_at' => now(),
            'decision_note' => trim($note),
        ]);

        if ($updated === 0) {
            throw new DomainException('This adjustment has already been decided.');
        }
    }

    /**
     * How many marks a failing course total is short of the lowest pass grade,
     * for showing only (never applied); null when it already passes.
     */
    public function gapToPass(ScoreAdjustment $item): ?string
    {
        return $this->gapToPassFor($item->registration, (string) $item->new_total);
    }

    protected function gapToPassFor(CourseRegistration $registration, string $total): ?string
    {
        if ($this->passes($registration, $total)) {
            return null;
        }

        $snapshot = $this->policy($registration->course, $registration->academicSession);
        $passMark = collect($snapshot->scale->bands)->filter(fn (GradeBand $band): bool => $band->isPass)->min(fn (GradeBand $band): int => $band->minScore);

        return Scaled::format($passMark - Scaled::parse($total, Scaled::SCORE), Scaled::SCORE, 2);
    }

    /**
     * A correction's item, checked: the student's mark, course total and
     * grade now and after.
     *
     * @return array{course_registration_id: int, student_id: int, original_total: string, new_total: string, original_grade: string, new_grade: string, crosses_pass_threshold: bool, assessment_id: int, original_score: ?string, new_score: string, delta: string, sign: int}
     *
     * @throws DomainException saying what is wrong
     */
    protected function correctionItem(CourseRegistration $registration, Assessment $assessment, string|int|float $newScore): array
    {
        if ($registration->status !== 'approved' || $registration->course_id !== $assessment->course_id || $registration->academic_session_id !== $assessment->academic_session_id) {
            throw new DomainException('Choose an assessment of the course and session the student is registered for.');
        }

        $snapshot = $this->policy($registration->course, $registration->academicSession);
        $mark = $this->number($newScore, 'The corrected mark');
        $max = Scaled::parse((string) $assessment->max_score, Scaled::SCORE);

        if ($mark > $max) {
            throw new DomainException('The corrected mark can\'t be more than the assessment\'s maximum of '.Scaled::format($max, Scaled::SCORE, 2).'.');
        }

        $current = $this->marks($registration)[$assessment->id] ?? null;

        if ($current === $mark) {
            throw new DomainException('That is already the student\'s mark.');
        }

        return [
            ...$this->item($registration, $snapshot, [$assessment->id => $mark], 0),
            'assessment_id' => $assessment->id,
            'original_score' => $current === null ? null : Scaled::format($current, Scaled::SCORE, 2),
            'new_score' => Scaled::format($mark, Scaled::SCORE, 2),
            'delta' => Scaled::format(abs($mark - ($current ?? 0)), Scaled::SCORE, 2),
            'sign' => $mark < ($current ?? 0) ? -1 : 1,
        ];
    }

    /**
     * A moderation's items, checked, and every student it can't be applied
     * to, with why. Adding marks to everyone leaves out the students whose
     * course total (with moderations already approved) is already a pass.
     *
     * @param  array<int, int>|null  $registrationIds  only these students; null for everyone approved for the course this session
     * @return array{items: array<int, array{course_registration_id: int, student_id: int, original_total: string, new_total: string, original_grade: string, new_grade: string, crosses_pass_threshold: bool, student: string, delta: string, sign: int}>, problems: array<int, string>}
     *
     * @throws DomainException when it can't be applied to anyone
     */
    protected function moderationItems(Course $course, AcademicSession $session, string|int|float $delta, ?array $registrationIds): array
    {
        $snapshot = $this->policy($course, $session);
        $text = trim((string) $delta);
        $negative = str_starts_with($text, '-');
        $amount = $this->number(ltrim($text, '+-'), 'The moderation');
        $signed = $negative ? -$amount : $amount;

        if ($amount === 0) {
            throw new DomainException('A moderation has to add or take away some marks.');
        }

        if ($snapshot->maxModerationDelta === 0) {
            throw new DomainException('The result policy in force doesn\'t allow moderation (its largest moderation is 0).');
        }

        $registrations = CourseRegistration::query()
            ->where('course_id', $course->id)
            ->where('academic_session_id', $session->id)
            ->where('status', 'approved')
            ->when($registrationIds !== null, fn ($query) => $query->whereKey($registrationIds))
            ->with(['student', 'course', 'academicSession'])
            ->get()
            ->sortBy('student.matric_number');

        if ($registrations->isEmpty()) {
            throw new DomainException('No approved students to moderate.');
        }

        // adding marks to everyone leaves out those already passing
        if ($registrationIds === null && ! $negative) {
            $grader = new GradeCalculator($snapshot->scale);
            $registrations = $registrations->reject(function (CourseRegistration $registration) use ($grader, $snapshot): bool {
                $total = array_sum($this->marks($registration)) + $this->approvedModeration($registration->id);

                return $grader->grade(Scaled::format(max(0, min($total, $snapshot->scale->courseTotal)), Scaled::SCORE))->band->isPass;
            });

            if ($registrations->isEmpty()) {
                throw new DomainException('Everyone approved for the course already passes it, so there is no one to add marks to.');
            }
        }

        $items = [];
        $problems = [];

        foreach ($registrations as $registration) {
            $already = $this->approvedModeration($registration->id);

            if (abs($already + $signed) > $snapshot->maxModerationDelta) {
                $problems[] = "{$registration->student->matric_number}: together with moderations already approved (".Scaled::format($already, Scaled::SCORE, 2).') this goes past the largest moderation of '.Scaled::format($snapshot->maxModerationDelta, Scaled::SCORE, 2).'.';

                continue;
            }

            try {
                $items[] = [
                    ...$this->item($registration, $snapshot, [], $signed),
                    'student' => "{$registration->student->name} ({$registration->student->matric_number})",
                    'delta' => Scaled::format($amount, Scaled::SCORE, 2),
                    'sign' => $negative ? -1 : 1,
                ];
            } catch (DomainException $exception) {
                $problems[] = "{$registration->student->matric_number}: {$exception->getMessage()}";
            }
        }

        return ['items' => $items, 'problems' => $problems];
    }

    /**
     * The batch and its items, checked and worked out.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    protected function create(Course $course, AcademicSession $session, string $kind, string $reason, User $user, array $items): ScoreAdjustmentBatch
    {
        return DB::transaction(function () use ($course, $session, $kind, $reason, $user, $items): ScoreAdjustmentBatch {
            $batch = ScoreAdjustmentBatch::create([
                'school_id' => $course->school_id,
                'academic_session_id' => $session->id,
                'course_id' => $course->id,
                'kind' => $kind,
                'reason' => trim($reason),
                'status' => ScoreAdjustmentBatch::PENDING,
                'crosses_pass_threshold' => in_array(true, array_column($items, 'crosses_pass_threshold'), true),
                'requested_by' => $user->id,
                'requested_at' => now(),
            ]);

            foreach ($items as $item) {
                $sign = $item['sign'];
                unset($item['sign'], $item['student']);
                $batch->items()->create([...$item, 'school_id' => $course->school_id, 'delta' => ($sign < 0 ? '-' : '').$item['delta']]);
            }

            return $batch;
        });
    }

    /**
     * Before approving, everything is worked out again from the marks as they
     * are now: a correction whose mark changed since it was asked for is
     * refused; totals, grades and whether a fail becomes a pass are updated.
     *
     * @param  Collection<int, ScoreAdjustment>  $items
     */
    protected function recheck(ScoreAdjustmentBatch $batch, Collection $items): void
    {
        foreach ($items as $item) {
            $registration = $item->registration;
            $snapshot = $this->policy($registration->course, $registration->academicSession);

            if ($batch->kind === ScoreAdjustmentBatch::CORRECTION) {
                $current = $this->marks($registration)[$item->assessment_id] ?? null;
                $asked = $item->original_score === null ? null : Scaled::parse((string) $item->original_score, Scaled::SCORE);

                if ($current !== $asked) {
                    throw new DomainException("{$registration->student->matric_number}'s mark has changed since this correction was asked for. Reject it and ask again.");
                }

                $fresh = $this->item($registration, $snapshot, [$item->assessment_id => Scaled::parse((string) $item->new_score, Scaled::SCORE)], 0);
            } else {
                $signed = Scaled::parse(ltrim((string) $item->delta, '-'), Scaled::SCORE) * (str_starts_with((string) $item->delta, '-') ? -1 : 1);

                if (abs($this->approvedModeration($registration->id) + $signed) > $snapshot->maxModerationDelta) {
                    throw new DomainException("{$registration->student->matric_number}: with the moderations approved since, this goes past the largest moderation.");
                }

                $fresh = $this->item($registration, $snapshot, [], $signed);
            }

            $item->update($fresh);
        }

        $batch->update(['crosses_pass_threshold' => $batch->items()->where('crosses_pass_threshold', true)->exists()]);
    }

    /**
     * The student's course total and grade now, and after the change.
     *
     * @param  array<int, int>  $markOverrides  assessment id => mark, at Scaled::SCORE
     * @return array{course_registration_id: int, student_id: int, original_total: string, new_total: string, original_grade: string, new_grade: string, crosses_pass_threshold: bool}
     *
     * @throws DomainException when the new total would fall outside 0 to the course total
     */
    protected function item(CourseRegistration $registration, PolicySnapshot $snapshot, array $markOverrides, int $moderation): array
    {
        $marks = $this->marks($registration);
        $before = array_sum($marks) + $this->approvedModeration($registration->id);
        $after = array_sum(array_replace($marks, $markOverrides)) + $this->approvedModeration($registration->id) + $moderation;

        if ($after < 0 || $after > $snapshot->scale->courseTotal) {
            throw new DomainException('the course total would be '.Scaled::format($after, Scaled::SCORE, 2).', outside 0 to '.Scaled::format($snapshot->scale->courseTotal, Scaled::SCORE, 2).'.');
        }

        $grader = new GradeCalculator($snapshot->scale);
        $old = $grader->grade(Scaled::format(max(0, min($before, $snapshot->scale->courseTotal)), Scaled::SCORE));
        $new = $grader->grade(Scaled::format($after, Scaled::SCORE));

        return [
            'course_registration_id' => $registration->id,
            'student_id' => $registration->student_id,
            'original_total' => Scaled::format($before, Scaled::SCORE, 2),
            'new_total' => Scaled::format($after, Scaled::SCORE, 2),
            'original_grade' => $old->band->label,
            'new_grade' => $new->band->label,
            'crosses_pass_threshold' => ! $old->band->isPass && $new->band->isPass,
        ];
    }

    /**
     * The student's recorded marks for the course this session, by
     * assessment (an absence counts as 0), at Scaled::SCORE.
     *
     * @return array<int, int>
     */
    protected function marks(CourseRegistration $registration): array
    {
        return AssessmentResult::query()
            ->where('course_registration_id', $registration->id)
            ->get()
            ->mapWithKeys(fn (AssessmentResult $result): array => [$result->assessment_id => Scaled::parse((string) ($result->score ?? '0'), Scaled::SCORE)])
            ->all();
    }

    /**
     * Approved moderations of a registration, added up, at Scaled::SCORE.
     */
    public function approvedModeration(int $registrationId): int
    {
        return (int) ScoreAdjustment::query()
            ->where('course_registration_id', $registrationId)
            ->whereHas('batch', fn ($query) => $query->where('kind', ScoreAdjustmentBatch::MODERATION)->where('status', ScoreAdjustmentBatch::APPROVED))
            ->get()
            ->sum(fn (ScoreAdjustment $item): int => Scaled::parse(ltrim((string) $item->delta, '-'), Scaled::SCORE) * (str_starts_with((string) $item->delta, '-') ? -1 : 1));
    }

    protected function passes(CourseRegistration $registration, mixed $total): bool
    {
        $snapshot = $this->policy($registration->course, $registration->academicSession);

        return (new GradeCalculator($snapshot->scale))->grade((string) $total)->band->isPass;
    }

    /**
     * Compiled results (not discarded) that hold any of these registrations.
     *
     * @param  Collection<int, ScoreAdjustment>  $items
     * @return Collection<int, ResultCompilation>
     */
    protected function compiledBatches(Collection $items): Collection
    {
        return ResultCompilation::query()
            ->whereIn('id', CourseResult::query()
                ->whereIn('course_registration_id', $items->pluck('course_registration_id'))
                ->join('semester_results', 'semester_results.id', '=', 'course_results.semester_result_id')
                ->select('semester_results.result_compilation_id'))
            ->where('status', '!=', ResultCompilation::DISCARDED)
            ->with(['department', 'academicSession'])
            ->get();
    }

    protected function policy(Course $course, AcademicSession $session): PolicySnapshot
    {
        if (blank($session->academic_year)) {
            throw new DomainException("The session \"{$session->name}\" has no academic year.");
        }

        return $this->policies->snapshot($course->school_id, $course->programme_type, (string) $session->academic_year)
            ?? throw new DomainException("No result policy is in force for {$course->code}'s programme in {$session->academic_year}.");
    }

    protected function ensureCanDecide(ScoreAdjustmentBatch $batch, User $user): void
    {
        if ($batch->school_id !== $user->school_id || ! ($user->isAdmin() || $user->isExamOfficer())) {
            throw new DomainException('Only the Admin or the Exam Officer of the school can decide adjustments.');
        }
    }

    protected function number(string|int|float $value, string $label): int
    {
        try {
            $scaled = Scaled::parse(is_float($value) ? rtrim(rtrim(sprintf('%.4F', $value), '0'), '.') : (string) $value, Scaled::SCORE);
        } catch (InvalidArgumentException) {
            throw new DomainException("{$label} must be a number of 0 or more with at most 2 decimals.");
        }

        if (! Scaled::hasAtMostDecimals($scaled, Scaled::SCORE, 2)) {
            throw new DomainException("{$label} can have at most 2 decimals.");
        }

        return $scaled;
    }

    protected function needReason(string $reason, string $message = 'Give a reason for this adjustment.'): void
    {
        if (trim($reason) === '') {
            throw new DomainException($message);
        }
    }
}
