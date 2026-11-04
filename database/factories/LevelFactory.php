<?php

namespace Database\Factories;

use App\Models\Level;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Level>
 */
class LevelFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(1, 9) * 100;

        return [
            'school_id' => School::factory(),
            'code' => "{$number}L",
            'name' => "{$number} Level",
            'programme_type' => 'degree',
            'sort_order' => $number,
        ];
    }
}
