<?php

// database/factories/CbtAnswerFactory.php

namespace Database\Factories;

use App\Models\CbtAttempt;
use App\Models\CbtQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

class CbtAnswerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'cbt_attempt_id' => CbtAttempt::factory(),
            'cbt_question_id' => CbtQuestion::factory(),
            'cbt_option_id' => null, // set explicitly for mcq/true_false answers
            'answer_text' => null,   // set explicitly for essay answers
            'is_correct' => null,    // null until graded
            'marks_awarded' => null,
        ];
    }

    /**
     * State: an mcq/true_false answer pointing at a specific option.
     */
    public function withOption(int $optionId, bool $isCorrect = false): static
    {
        return $this->state(fn () => [
            'cbt_option_id' => $optionId,
            'is_correct' => $isCorrect,
        ]);
    }

    /**
     * State: an essay answer (free text, ungraded until a staff member scores it).
     */
    public function essay(?string $text = null): static
    {
        return $this->state(fn () => [
            'answer_text' => $text ?? fake()->paragraph(),
            'cbt_option_id' => null,
        ]);
    }
}
