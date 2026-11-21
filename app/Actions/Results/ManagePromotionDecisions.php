<?php

namespace App\Actions\Results;

use App\Models\AcademicSession;
use App\Models\PromotionDecision;
use App\Models\PromotionRule;
use App\Models\ResultPolicyVersion;
use App\Models\Student;
use App\Models\StudentLevelHistory;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Deciding promotions: approving the recommendation (or another outcome the
 * rules have, with a reason), rejecting it, and applying approved ones in
 * the next academic year: the student moves up, stays, graduates or leaves,
 * with a level-history row pointing back at the decision. The Admin and the
 * Exam Officer can do every step. Nothing is decided while a semester of the
 * year is not finalized, and nothing applied is ever undone. Without anyone
 * deciding, applyAutomatically() approves and applies the recommendations
 * once the next academic year has begun.
 */
class ManagePromotionDecisions
{
    public function __construct(private readonly EvaluatePromotions $evaluate) {}

    /**
     * @param  string|null  $outcome  another outcome the rules have, instead of the recommended one
     *
     * @throws DomainException saying why not
     */
    public function approve(PromotionDecision $decision, User $user, ?string $outcome = null, ?string $reason = null, ?string $note = null): void
    {
        $this->ensureCanManage($decision, $user);
        $overriding = $outcome !== null && $outcome !== $decision->recommended_outcome;

        if ($overriding && blank($reason)) {
            throw new DomainException('Say why the outcome differs from the recommended one.');
        }

        if ($overriding && ! array_key_exists($outcome, $decision->outcomes)) {
            throw new DomainException('The promotion rules in force have no "'.(PromotionRule::OUTCOMES[$outcome] ?? $outcome).'" outcome.');
        }

        DB::transaction(function () use ($decision, $user, $outcome, $overriding, $reason, $note): void {
            $decision = $this->lock($decision, [PromotionDecision::RECOMMENDED, PromotionDecision::REJECTED, PromotionDecision::APPROVED]);
            $this->ensureYearFinalized($decision);

            $decision->update([
                'status' => PromotionDecision::APPROVED,
                'final_outcome' => $overriding ? $outcome : null,
                'final_movement' => $overriding ? $this->movementFor($decision, (string) $outcome) : null,
                'final_status' => $overriding ? $decision->outcomes[$outcome]['sets_academic_status'] : null,
                'override_reason' => $overriding ? trim((string) $reason) : null,
                'decision_note' => filled($note) ? trim((string) $note) : null,
                'decided_by' => $user->id,
                'decided_at' => now(),
            ]);
        });
    }

    /**
     * Approves each recommendation as it is; any that can't be are left and
     * listed with why.
     *
     * @param  iterable<PromotionDecision>  $decisions
     * @return array{done: int, skipped: array<int, string>}
     */
    public function approveMany(iterable $decisions, User $user): array
    {
        return $this->many($decisions, fn (PromotionDecision $decision) => $this->approve($decision, $user));
    }

    /**
     * @throws DomainException without a note, or once applied
     */
    public function reject(PromotionDecision $decision, string $note, User $user): void
    {
        $this->ensureCanManage($decision, $user);

        if (trim($note) === '') {
            throw new DomainException('Say why it is rejected.');
        }

        DB::transaction(function () use ($decision, $note, $user): void {
            $decision = $this->lock($decision, [PromotionDecision::RECOMMENDED, PromotionDecision::APPROVED]);

            $decision->update([
                'status' => PromotionDecision::REJECTED,
                'final_outcome' => null,
                'final_movement' => null,
                'final_status' => null,
                'override_reason' => null,
                'decision_note' => trim($note),
                'decided_by' => $user->id,
                'decided_at' => now(),
            ]);
        });
    }

    /**
     * Moves the student as decided, in one go: the next level (with their
     * core courses allocated as for any level change), the same level, or
     * graduated or withdrawn, and a level-history row pointing at the
     * decision.
     *
     * @throws DomainException saying why not
     */
    public function apply(PromotionDecision $decision, User $user): void
    {
        $this->ensureCanManage($decision, $user);

        DB::transaction(function () use ($decision, $user): void {
            $decision = $this->lock($decision, [PromotionDecision::APPROVED]);
            $this->ensureYearFinalized($decision);

            if ($decision->replacesAnAppliedDecision()) {
                throw new DomainException("{$decision->student->matric_number}'s promotion for {$decision->academic_year} was already applied before the results changed. It is never undone: change the student's level or status by hand if the new outcome needs it.");
            }

            $current = AcademicSession::currentFor($decision->school_id);
            $next = (ResultPolicyVersion::startYear($decision->academic_year) + 1).'/'.(ResultPolicyVersion::startYear($decision->academic_year) + 2);

            if ($current?->academic_year !== $next) {
                throw new DomainException("Promotions for {$decision->academic_year} are applied once the current session is in {$next}.");
            }

            $student = Student::query()->whereKey($decision->student_id)->lockForUpdate()->firstOrFail();

            if ($student->level !== $decision->level_code || ! $student->isActive()) {
                throw new DomainException("{$student->matric_number} is no longer an active student on {$decision->level_code}, so this can't be applied.");
            }

            $reason = "Promotion {$decision->academic_year}: ".(PromotionRule::OUTCOMES[$decision->outcome()] ?? $decision->outcome());
            $movement = $decision->movement();
            $status = match ($movement) {
                'graduate' => Student::GRADUATED,
                default => $decision->academicStatus() ?? ($movement === 'none' ? Student::WITHDRAWN : Student::ACTIVE),
            };

            if ($movement === 'next') {
                $levels = $student->department->progressionPath?->levelCodes() ?? [];
                $position = array_search($decision->level_code, $levels, true);
                $nextLevel = $position === false ? null : ($levels[(int) $position + 1] ?? null);

                if ($nextLevel === null) {
                    throw new DomainException("{$decision->level_code} has no next level on {$student->matric_number}'s path.");
                }

                $student->academic_status = $status;
                $student->level = $nextLevel;
                $student->levelChangeReason = $reason;
                $student->levelChangePromotionDecisionId = $decision->id;
                $student->save();
            } else {
                $student->update(['academic_status' => $status]);
                StudentLevelHistory::create([
                    'school_id' => $student->school_id,
                    'student_id' => $student->id,
                    'from_level_code' => $student->level,
                    'to_level_code' => $student->level,
                    'academic_year' => $current->academic_year,
                    'promotion_decision_id' => $decision->id,
                    'changed_by' => $user->name,
                    'user_id' => $user->id,
                    'reason' => $reason.' ('.mb_strtolower(PromotionDecision::MOVEMENTS[$movement] ?? $movement).')',
                    'changed_at' => now(),
                ]);
            }

            $decision->update(['status' => PromotionDecision::APPLIED, 'applied_by' => $user->id, 'applied_at' => now()]);

            Log::info('Promotion applied', ['school_id' => $decision->school_id, 'promotion_decision_id' => $decision->id, 'movement' => $movement, 'user_id' => $user->id]);
        });
    }

    /**
     * @param  iterable<PromotionDecision>  $decisions
     * @return array{done: int, skipped: array<int, string>}
     */
    public function applyMany(iterable $decisions, User $user): array
    {
        return $this->many($decisions, fn (PromotionDecision $decision) => $this->apply($decision, $user));
    }

    /**
     * Promotion without anyone deciding it: once the school's current session
     * is in the next academic year, the previous year's recommendations are
     * approved as they are and every approved decision is applied, as the
     * user. Runs after results are finalized and when a session is made
     * current. A rejected decision, or one that can't be approved or applied
     * (e.g. it replaces an applied one), is left for a person.
     *
     * @return array{done: int, skipped: array<int, string>} how many were applied, and those that couldn't be
     */
    public function applyAutomatically(int $schoolId, User $user): array
    {
        $current = AcademicSession::currentFor($schoolId);

        if ($current === null || blank($current->academic_year) || $user->school_id !== $schoolId) {
            return ['done' => 0, 'skipped' => []];
        }

        $start = ResultPolicyVersion::startYear((string) $current->academic_year) - 1;
        $previousYear = $start.'/'.($start + 1);
        $decisions = fn (string $status) => PromotionDecision::query()
            ->current()
            ->where('school_id', $schoolId)
            ->where('academic_year', $previousYear)
            ->where('status', $status)
            ->with(['student', 'department'])
            ->get();

        $this->approveMany($decisions(PromotionDecision::RECOMMENDED), $user);
        $result = $this->applyMany($decisions(PromotionDecision::APPROVED), $user);

        if ($result['done'] > 0 || $result['skipped'] !== []) {
            Log::info('Promotions applied automatically', ['school_id' => $schoolId, 'academic_year' => $previousYear, 'applied' => $result['done'], 'skipped' => $result['skipped'], 'user_id' => $user->id]);
        }

        return $result;
    }

    /**
     * Where an outcome moves this student: as the rules say, except that on
     * the final level only Promote graduates and any other outcome that would
     * move them up keeps them there.
     */
    public function movementFor(PromotionDecision $decision, string $outcome): string
    {
        $movement = $decision->outcomes[$outcome]['level_movement'];

        if (! $decision->is_final_level || $movement !== 'next') {
            return $movement;
        }

        return $outcome === 'promote' ? 'graduate' : 'final_stay';
    }

    /**
     * @param  iterable<PromotionDecision>  $decisions
     * @param  callable(PromotionDecision): void  $step
     * @return array{done: int, skipped: array<int, string>}
     */
    protected function many(iterable $decisions, callable $step): array
    {
        $done = 0;
        $skipped = [];

        foreach ($decisions as $decision) {
            try {
                $step($decision);
                $done++;
            } catch (DomainException $exception) {
                $skipped[] = "{$decision->student->matric_number}: {$exception->getMessage()}";
            }
        }

        return ['done' => $done, 'skipped' => $skipped];
    }

    /**
     * The decision as it is now, locked, if it is still current and in one
     * of these statuses.
     *
     * @param  array<int, string>  $statuses
     */
    protected function lock(PromotionDecision $decision, array $statuses): PromotionDecision
    {
        $fresh = PromotionDecision::query()->whereKey($decision->id)->lockForUpdate()->with(['student', 'department'])->firstOrFail();

        if (! $fresh->is_current) {
            throw new DomainException('This decision was superseded: the results it was worked out from changed. Look at the current one.');
        }

        if (! in_array($fresh->status, $statuses, true)) {
            throw new DomainException('This decision is '.mb_strtolower(PromotionDecision::STATUSES[$fresh->status]).'.');
        }

        return $fresh;
    }

    protected function ensureYearFinalized(PromotionDecision $decision): void
    {
        $year = $this->evaluate->yearStatus($decision->department, $decision->level_code, $decision->academic_year);

        if (! $year['complete']) {
            throw new DomainException("A semester of {$decision->academic_year} is no longer finalized (".implode('; ', $year['missing']).'). Finalize it first.');
        }
    }

    protected function ensureCanManage(PromotionDecision $decision, User $user): void
    {
        if ($decision->school_id !== $user->school_id || ! ($user->isAdmin() || $user->isExamOfficer())) {
            throw new DomainException('Only the Admin or the Exam Officer of the school can decide promotions.');
        }
    }
}
