<?php

namespace App\Actions\Cbt;

use App\Models\CbtAttempt;
use App\Models\CbtOption;
use App\Models\CbtQuestion;

/**
 * The questions a student sees and the answers saved so far. It is built
 * field by field, so the correct answers can never leak: options carry only
 * an id and their text. When the CBT shuffles, the order is fixed per attempt
 * (from the attempt's seed), so a refresh shows the same order.
 */
class BuildCbtPaper
{
    /**
     * @return array{questions: array<int, array<string, mixed>>, answers: array<int, array<string, mixed>>}
     */
    public function handle(CbtAttempt $attempt): array
    {
        $cbt = $attempt->cbtTest;
        $seed = (string) $attempt->seed;

        $questions = $cbt->questions()->with('options')->orderBy('order')->orderBy('id')->get();

        if ($cbt->shuffle_questions) {
            $questions = $questions->sortBy(fn (CbtQuestion $question): int => crc32($seed.'-q-'.$question->id))->values();
        }

        $paper = $questions->values()->map(function (CbtQuestion $question, int $index) use ($cbt, $seed): array {
            $options = $question->options->sortBy('order')->values();

            if ($cbt->shuffle_options && $question->type === 'mcq') {
                $options = $options->sortBy(fn (CbtOption $option): int => crc32($seed.'-o-'.$option->id))->values();
            }

            return [
                'id' => $question->id,
                'number' => $index + 1,
                'text' => $question->question_text,
                'type' => $question->type,
                'marks' => $question->marks,
                'options' => $options->map(fn (CbtOption $option): array => ['id' => $option->id, 'text' => $option->option_text])->all(),
            ];
        })->all();

        $answers = $attempt->answers()->get()->mapWithKeys(fn ($answer): array => [
            $answer->cbt_question_id => [
                'option_id' => $answer->cbt_option_id,
                'revision' => $answer->revision,
                'flagged' => $answer->flagged,
            ],
        ])->all();

        return ['questions' => $paper, 'answers' => $answers];
    }
}
