<?php

namespace App\Actions\Cbt;

use App\Models\CbtAnswer;
use App\Models\CbtAttempt;
use App\Models\CbtOption;
use App\Models\CbtQuestion;
use Illuminate\Support\Facades\DB;

/**
 * Saves a batch of a student's answers. It is idempotent: each answer carries
 * a per-question revision from the browser and the server only ever keeps the
 * highest one, so a retried, duplicated or out-of-order request (including
 * answers queued while offline) can never roll an answer back or create a
 * second row. Returns, for each question, the revision the server now holds,
 * which is how the browser knows what has really been saved.
 *
 * The score is never accepted from the browser; it is calculated on submit.
 */
class SaveCbtAnswers
{
    public function __construct(private readonly FinalizeExpiredCbtAttempts $expiry) {}

    /**
     * @param  array<int, array{question_id: int, option_id: int|null, revision: int, flagged?: bool}>  $answers
     * @return array<string, mixed>
     *
     * @throws CbtAttemptException
     */
    public function handle(CbtAttempt $attempt, ?string $token, array $answers): array
    {
        // past the deadline and grace: end it now (outside the write transaction, so it is kept)
        $this->expiry->one($attempt);

        return DB::transaction(function () use ($attempt, $token, $answers): array {
            $fresh = CbtAttempt::query()->lockForUpdate()->with('cbtTest')->findOrFail($attempt->id);
            $window = CbtAttemptGuard::check($fresh, $token);

            $questionIds = collect($answers)->pluck('question_id')->unique()->values();

            $questions = CbtQuestion::query()->where('cbt_test_id', $fresh->cbt_test_id)->whereIn('id', $questionIds)->get()->keyBy('id');
            $options = CbtOption::query()->whereIn('cbt_question_id', $questions->keys())->get(['id', 'cbt_question_id'])->groupBy('cbt_question_id');
            $existing = CbtAnswer::query()->where('cbt_attempt_id', $fresh->id)->whereIn('cbt_question_id', $questionIds)->get()->keyBy('cbt_question_id');

            $now = now();
            $rows = [];
            $acknowledged = [];

            foreach ($answers as $answer) {
                $questionId = (int) $answer['question_id'];
                $optionId = $answer['option_id'] ?? null;

                if (! $questions->has($questionId)) {
                    throw new CbtAttemptException('invalid_question', 'An answer refers to a question that is not in this CBT.', 422);
                }

                if ($optionId !== null && ! $options->get($questionId, collect())->contains('id', (int) $optionId)) {
                    throw new CbtAttemptException('invalid_option', 'An answer refers to an option that does not belong to its question.', 422);
                }

                $revision = (int) $answer['revision'];
                $held = $existing->get($questionId);

                // an older or repeated revision changes nothing (this is what makes retries safe)
                if ($held !== null && $held->revision >= $revision) {
                    $acknowledged[$questionId] = $held->revision;

                    continue;
                }

                $rows[$questionId] = [
                    'cbt_attempt_id' => $fresh->id,
                    'cbt_question_id' => $questionId,
                    'cbt_option_id' => $optionId,
                    'revision' => $revision,
                    'flagged' => (bool) ($answer['flagged'] ?? false),
                    'answered_at' => $now,
                    'created_at' => $held?->created_at ?? $now,
                    'updated_at' => $now,
                ];
                $acknowledged[$questionId] = $revision;
            }

            if ($rows !== []) {
                CbtAnswer::upsert(array_values($rows), ['cbt_attempt_id', 'cbt_question_id'], ['cbt_option_id', 'revision', 'flagged', 'answered_at', 'updated_at']);
            }

            $fresh->update(['last_heartbeat_at' => $now]);

            if ($window === CbtAttemptGuard::GRACE && $rows !== []) {
                $fresh->recordEvent('late_answers_accepted', false, ['count' => count($rows), 'seconds_after_deadline' => (int) $fresh->expires_at->diffInSeconds($now)]);
            }

            return ['acknowledged' => $acknowledged, 'saved' => count($rows)] + AttemptState::for($fresh->fresh());
        });
    }
}
