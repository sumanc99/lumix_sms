<?php

namespace App\Actions\Results;

use App\Models\OpeningBalance;
use App\Models\PromotionDecision;
use App\Models\ResultCompilation;
use App\Models\ResultCompilationEvent;
use App\Models\SchoolResultSetting;
use App\Models\SemesterResult;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Moves a batch of results through its steps: compiled → submitted →
 * approved → finalized (or all three at once), discarded before it was ever
 * finalized, and reopened once finalized. The Admin and the Exam Officer can
 * take every step, except that finalizing and reopening follow the school's
 * workflow settings. A batch out of date must be compiled again first.
 * Finalizing locks the opening balances of its students and, once the
 * whole year is finalized, works out its promotions, which are applied
 * automatically as soon as a session of the next academic year is current. Every step is
 * recorded, noting when the person who took it also took the step before.
 */
class ResultBatchLifecycle
{
    public function submit(ResultCompilation $batch, User $user): void
    {
        $this->step($batch, $user, ResultCompilation::COMPILED, ResultCompilation::SUBMITTED, 'submitted');
    }

    public function approve(ResultCompilation $batch, User $user): void
    {
        $this->step($batch, $user, ResultCompilation::SUBMITTED, ResultCompilation::APPROVED, 'approved');
    }

    /**
     * @throws DomainException when the user may not finalize, or the batch isn't approved
     */
    public function finalize(ResultCompilation $batch, User $user): void
    {
        $this->ensureCanFinalize($batch, $user);
        $this->step($batch, $user, ResultCompilation::APPROVED, ResultCompilation::FINALIZED, 'finalized');
        app(EvaluatePromotions::class)->afterFinalizing($batch->refresh(), $user);
        app(ManagePromotionDecisions::class)->applyAutomatically($batch->school_id, $user);
    }

    /**
     * The three steps at once, for a school where one person does them all;
     * each is recorded as its own step.
     */
    public function submitApproveAndFinalize(ResultCompilation $batch, User $user): void
    {
        $this->ensureCanFinalize($batch, $user);

        DB::transaction(function () use ($batch, $user): void {
            $this->submit($batch, $user);
            $this->approve($batch, $user);
            $this->finalize($batch, $user);
        });
    }

    /**
     * Throws the results away (the batch row and its history stay). Only for
     * a batch that was never finalized and isn't submitted yet.
     *
     * @throws DomainException saying why not
     */
    public function discard(ResultCompilation $batch, string $reason, User $user): void
    {
        $this->needReason($reason);
        $this->ensureCanManage($batch, $user);

        DB::transaction(function () use ($batch, $reason, $user): void {
            $batch = $this->lock($batch);

            if ($batch->status !== ResultCompilation::COMPILED || $batch->wasEverFinalized()) {
                throw new DomainException($batch->wasEverFinalized()
                    ? 'These results were finalized before, so they can\'t be discarded. Compile them again instead.'
                    : 'Only results that are compiled and not yet submitted can be discarded.');
            }

            $batch->semesterResults()->get()->each->delete();
            $batch->update(['status' => ResultCompilation::DISCARDED, 'is_stale' => false]);
            $this->record($batch, 'discarded', $user, $reason);
        });
    }

    /**
     * Opens finalized results again so they can be corrected and compiled
     * again. Compiling them again restates the later semesters of these
     * students (see reopenPreview()).
     *
     * @throws DomainException saying why not
     */
    public function reopen(ResultCompilation $batch, string $reason, User $user): void
    {
        $this->needReason($reason);

        if (! SchoolResultSetting::forSchool($batch->school_id)->canReopen($user)) {
            throw new DomainException('The school\'s workflow settings don\'t let you reopen finalized results.');
        }

        DB::transaction(function () use ($batch, $reason, $user): void {
            $batch = $this->lock($batch);

            if ($batch->status !== ResultCompilation::FINALIZED) {
                throw new DomainException('Only finalized results can be reopened.');
            }

            $batch->update(['status' => ResultCompilation::REOPENED, 'reopened_by' => $user->id, 'reopened_at' => now()]);
            $this->record($batch, 'reopened', $user, $reason);
        });
    }

    /**
     * What reopening touches: the later semester results of these students,
     * whose cumulative figures are restated when this batch is compiled
     * again, the batches they are in, and the year's promotion decisions for
     * the batch's students by status (applied ones are never undone;
     * graduations are counted apart).
     *
     * @return array{later_results: int, students: int, batches: array<int, string>, promotions: array<string, int>, graduations: int}
     */
    public function reopenPreview(ResultCompilation $batch): array
    {
        $later = SemesterResult::query()
            ->whereIn('student_id', $batch->semesterResults()->select('student_id'))
            ->where('semester_order', '>', $batch->semester_order)
            ->with('compilation.academicSession', 'compilation.department')
            ->get();

        $decisions = PromotionDecision::query()
            ->current()
            ->whereIn('student_id', $batch->semesterResults()->select('student_id'))
            ->where('academic_year', $batch->academicSession->academic_year)
            ->get();

        return [
            'later_results' => $later->count(),
            'students' => $later->pluck('student_id')->unique()->count(),
            'batches' => $later->pluck('compilation')->unique('id')->map(fn (ResultCompilation $other): string => "{$other->department->name} {$other->level_code}, {$other->academicSession->name} (".mb_strtolower(ResultCompilation::STATUSES[$other->status]).')')->values()->all(),
            'promotions' => $decisions->countBy('status')->all(),
            'graduations' => $decisions->where('status', PromotionDecision::APPLIED)->filter(fn (PromotionDecision $decision): bool => $decision->movement() === 'graduate')->count(),
        ];
    }

    /**
     * A note for the person about to take a step: they took the step before
     * it too, and the school asks to be told. Null when there is nothing to say.
     */
    public function samePersonWarning(ResultCompilation $batch, User $user): ?string
    {
        if (! SchoolResultSetting::forSchool($batch->school_id)->warn_same_person) {
            return null;
        }

        $previous = match ($batch->status) {
            ResultCompilation::COMPILED => ['compiled_by', 'compiled'],
            ResultCompilation::SUBMITTED => ['submitted_by', 'submitted'],
            ResultCompilation::APPROVED => ['approved_by', 'approved'],
            default => null,
        };

        return $previous !== null && $batch->{$previous[0]} === $user->id
            ? "You also {$previous[1]} these results. The school asks for a second person where possible; you can still go on."
            : null;
    }

    public function userCanFinalize(ResultCompilation $batch, User $user): bool
    {
        return SchoolResultSetting::forSchool($batch->school_id)->canFinalize($user);
    }

    public function userCanReopen(ResultCompilation $batch, User $user): bool
    {
        return SchoolResultSetting::forSchool($batch->school_id)->canReopen($user);
    }

    protected function step(ResultCompilation $batch, User $user, string $from, string $to, string $event): void
    {
        $this->ensureCanManage($batch, $user);

        DB::transaction(function () use ($batch, $user, $from, $to, $event): void {
            $locked = $this->lock($batch);

            if ($locked->is_stale) {
                throw new DomainException('These results are out of date: something they depend on changed since they were compiled. Compile them again first.');
            }

            if ($locked->status !== $from) {
                throw new DomainException('These results are '.mb_strtolower(ResultCompilation::STATUSES[$locked->status] ?? $locked->status).', so they can\'t be '.$event.' now.');
            }

            $warning = $this->samePersonWarning($locked, $user);

            $locked->update(['status' => $to, "{$event}_by" => $user->id, "{$event}_at" => now()]);
            $this->record($locked, $event, $user, null, $warning !== null ? ['same_person' => true] : null);

            if ($to === ResultCompilation::FINALIZED) {
                OpeningBalance::query()
                    ->whereIn('student_id', $locked->semesterResults()->select('student_id'))
                    ->whereNull('locked_at')
                    ->update(['locked_at' => now()]);
            }

            $batch->setRawAttributes($locked->getAttributes(), true);
        });
    }

    protected function ensureCanManage(ResultCompilation $batch, User $user): void
    {
        if ($batch->school_id !== $user->school_id || ! ($user->isAdmin() || $user->isExamOfficer())) {
            throw new DomainException('Only the Admin or the Exam Officer of the school can do this.');
        }
    }

    protected function ensureCanFinalize(ResultCompilation $batch, User $user): void
    {
        if (! $this->userCanFinalize($batch, $user)) {
            throw new DomainException('The school\'s workflow settings don\'t let you finalize results.');
        }
    }

    protected function needReason(string $reason): void
    {
        if (trim($reason) === '') {
            throw new DomainException('Give a reason.');
        }
    }

    protected function lock(ResultCompilation $batch): ResultCompilation
    {
        return ResultCompilation::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    protected function record(ResultCompilation $batch, string $event, User $user, ?string $note, ?array $data = null): void
    {
        ResultCompilationEvent::create([
            'result_compilation_id' => $batch->id,
            'event' => $event,
            'by' => $user->name,
            'user_id' => $user->id,
            'note' => $note !== null ? trim($note) : null,
            'data' => $data,
            'happened_at' => now(),
        ]);

        Log::info("Results {$event}", ['school_id' => $batch->school_id, 'result_compilation_id' => $batch->id, 'user_id' => $user->id]);
    }
}
