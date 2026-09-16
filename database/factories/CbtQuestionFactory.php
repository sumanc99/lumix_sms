<?php

namespace Database\Factories;

use App\Models\CbtQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CbtQuestion>
 */
class CbtQuestionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'question_text' => fake()->sentence() . '?',
            'type' => 'mcq',
            'marks' => fake()->randomElement([1, 2, 5]),
            'order' => 0,
        ];
    }

    /**
     * State: a true/false question.
     */
    public function trueFalse(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'true_false',
        ]);
    }

    /**
     * State: an essay question (manually graded).
     */
    public function essay(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'essay',
        ]);
    }
}