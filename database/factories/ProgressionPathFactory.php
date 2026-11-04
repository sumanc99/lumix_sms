<?php

namespace Database\Factories;

use App\Models\ProgressionPath;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProgressionPath>
 */
class ProgressionPathFactory extends Factory
{
    /**
     * Levels are added with setLevels(), since they must exist in the school.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'name' => fake()->unique()->words(3, true),
            'programme_type' => 'degree',
        ];
    }

    public function diploma(): static
    {
        return $this->state(fn () => ['programme_type' => 'diploma']);
    }
}
