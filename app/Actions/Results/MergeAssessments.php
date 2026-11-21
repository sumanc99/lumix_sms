<?php

namespace App\Actions\Results;

use App\Models\Assessment;
use App\Models\AssessmentMerge;
use App\Models\AssessmentResult;
use App\Models\ResultCompilation;
use App\Models\User;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Joins two assessments of one course and semester into one, e.g. a CBT and
 * the assessment created for students who came after it closed. The marks of
 * the merged assessment move into the kept one, keeping their history and
 * CBT attempt, converted to the kept maximum when the two differ (each
 * conversion added to the mark's history). A student marked in both keeps
 * the higher mark (compared out of the kept maximum; absent is lowest) in
 * the kept assessment, and the lower one is dropped. The merged
 * assessment is then deleted, and its CBT (if any) points at the kept one and
 * can't be reopened. Everything is recorded in an AssessmentMerge.
 *
 * Both must be finalized, of the same type, and not under locked results.
 */
class MergeAssessments
{
    /**
     * What merging would do, without doing it.
     *
     * @return array{moving: int, converting: int, both: Collection<int, AssessmentResult>, raising: int}
     *
     * @throws DomainException saying why they can't be merged
     */
    public function preview(Assessment $merged, Assessment $kept, User $user): array
    {
        $this->ensureMergeable($merged, $kept, $user);
        [$moving, $both] = $this->split($merged, $kept);
        $keptMarks = $kept->results()->pluck('score', 'student_id');

        return [
            'moving' => $moving->count(),
            'converting' => $moving->filter(fn (AssessmentResult $result): bool => $this->converted($result, $merged, $kept) !== null)->count(),
            'both' => $both,
            'raising' => $both->filter(fn (AssessmentResult $result): bool => $this->isHigher($this->inKeptMaximum($result, $merged, $kept), $keptMarks[$result->student_id]))->count(),
        ];
    }

    /**
     * @throws DomainException saying why they can't be merged
     */
    public function handle(Assessment $merged, Assessment $kept, string $reason, User $user): AssessmentMerge
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new DomainException('Give a reason (at least 5 characters).');
        }

        $this->ensureMergeable($merged, $kept, $user);

        return DB::transaction(function () use ($merged, $kept, $reason, $user): AssessmentMerge {
            Assessment::query()->whereKey([$merged->id, $kept->id])->lockForUpdate()->get();
            [$moving, $both] = $this->split($merged, $kept);
            $converted = 0;
            $dropped = [];

            foreach ($both as $result) {
                $keptResult = $kept->results()->where('student_id', $result->student_id)->sole();
                $score = $this->inKeptMaximum($result, $merged, $kept);

                if ($this->isHigher($score, $keptResult->score)) {
                    $dropped[] = ['student_id' => $result->student_id, 'score' => $this->asString($keptResult->score), 'from' => $kept->title];
                    $keptResult->changes()->create([
                        'old_score' => $keptResult->score,
                        'new_score' => $score,
                        'source' => 'merge',
                        'changed_by' => $user->id,
                        'changed_at' => now(),
                    ]);
                    $keptResult->update(['score' => $score, 'status' => AssessmentResult::RECORDED]);
                } else {
                    $dropped[] = ['student_id' => $result->student_id, 'score' => $this->asString($result->score), 'from' => $merged->title];
                }

                $result->delete();
            }

            foreach ($moving as $result) {
                $score = $this->converted($result, $merged, $kept);

                if ($score !== null) {
                    $result->changes()->create([
                        'old_score' => $result->score,
                        'new_score' => $score,
                        'source' => 'merge',
                        'changed_by' => $user->id,
                        'changed_at' => now(),
                    ]);
                    $converted++;
                }

                $result->update(['assessment_id' => $kept->id, 'score' => $score ?? $result->score]);
            }

            $merge = AssessmentMerge::create([
                'school_id' => $kept->school_id,
                'course_id' => $kept->course_id,
                'academic_session_id' => $kept->academic_session_id,
                'assessment_id' => $kept->id,
                'merged_title' => $merged->title,
                'merged_type' => $merged->type,
                'merged_max_score' => $merged->max_score,
                'merged_cbt_test_id' => $merged->cbt_test_id,
                'kept_max_score' => $kept->max_score,
                'moved_result_ids' => $moving->pluck('id')->all(),
                'converted_count' => $converted,
                'dropped_marks' => $dropped ?: null,
                'reason' => trim($reason),
                'merged_by' => $user->id,
            ]);

            $cbt = $merged->cbtTest;
            $merged->delete();

            if ($cbt !== null) {
                $cbt->update(['merged_into_assessment_id' => $kept->id]);
                $cbt->recordEvent('merged', $user, $cbt->status, $cbt->status, trim($reason), ['into_assessment_id' => $kept->id, 'assessment_merge_id' => $merge->id]);
            }

            Log::info('Assessments merged', [
                'school_id' => $kept->school_id,
                'assessment_merge_id' => $merge->id,
                'kept_assessment_id' => $kept->id,
                'moved' => $moving->count(),
                'converted' => $converted,
                'marked_in_both' => $both->count(),
                'user_id' => $user->id,
            ]);

            return $merge;
        });
    }

    /**
     * @throws DomainException
     */
    protected function ensureMergeable(Assessment $merged, Assessment $kept, User $user): void
    {
        if (! $user->can('recordResults', [$kept->course, $kept->type])) {
            throw new DomainException('Only the Admin or the Exam Officer can merge assessments.');
        }

        if ($merged->is($kept)) {
            throw new DomainException('Choose a different assessment to merge into.');
        }

        if ($merged->course_id !== $kept->course_id || $merged->academic_session_id !== $kept->academic_session_id) {
            throw new DomainException('Only assessments of the same course and semester can be merged.');
        }

        if ($merged->type !== $kept->type) {
            throw new DomainException('A test and an exam can\'t be merged; both must be tests or both exams.');
        }

        foreach ([$merged, $kept] as $assessment) {
            if (! $assessment->isFinalized()) {
                throw new DomainException("\"{$assessment->title}\" is not finalized. Finalize both before merging.");
            }

            if ($assessment->hasLockedResults()) {
                throw new DomainException(ResultCompilation::LOCKED_MESSAGE);
            }
        }
    }

    /**
     * The merged assessment's marks: those that move, and those of students
     * who also have a mark in the kept one.
     *
     * @return array{0: Collection<int, AssessmentResult>, 1: Collection<int, AssessmentResult>}
     */
    protected function split(Assessment $merged, Assessment $kept): array
    {
        $alreadyMarked = $kept->results()->pluck('student_id')->flip();

        return $merged->results()->with('student')->orderBy('id')->get()
            ->partition(fn (AssessmentResult $result): bool => ! $alreadyMarked->has($result->student_id))
            ->map->values()
            ->all();
    }

    /**
     * The merged mark out of the kept maximum (null when absent).
     */
    protected function inKeptMaximum(AssessmentResult $result, Assessment $merged, Assessment $kept): ?float
    {
        return $this->converted($result, $merged, $kept) ?? ($result->score === null ? null : (float) $result->score);
    }

    /**
     * Whether a mark beats another; absent (null) is below any mark.
     */
    protected function isHigher(?float $score, mixed $than): bool
    {
        return $score !== null && ($than === null || $score > (float) $than);
    }

    protected function asString(mixed $score): ?string
    {
        return $score === null ? null : number_format((float) $score, 2, '.', '');
    }

    /**
     * The mark converted to the kept maximum, or null when it stays as it is.
     */
    protected function converted(AssessmentResult $result, Assessment $merged, Assessment $kept): ?float
    {
        if ($result->score === null || (float) $merged->max_score === (float) $kept->max_score) {
            return null;
        }

        $score = min((float) $kept->max_score, round((float) $result->score * (float) $kept->max_score / (float) $merged->max_score, 2));

        return $score === (float) $result->score ? null : $score;
    }
}
