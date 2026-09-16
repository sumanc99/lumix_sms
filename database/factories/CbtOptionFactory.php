<?php

namespace Database\Factories;

use App\Models\CbtQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\CbtOption>
 */
class CbtOptionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'cbt_question_id' => CbtQuestion::factory(),
            'option_text' => fake()->sentence(3),
            'is_correct' => false,
            'order' => 0,
        ];
    }

    public function correct(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_correct' => true,
        ]);
    }

    public function incorrect(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_correct' => false,
        ]);
    }
}