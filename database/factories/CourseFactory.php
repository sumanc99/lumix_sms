<?php
// database/factories/CourseFactory.php

namespace Database\Factories;

use App\Models\Department;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

class CourseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'department_id' => Department::factory(),
            'code' => strtoupper(fake()->unique()->lexify('???')) . fake()->numberBetween(100, 499),
            'title' => fake()->sentence(3),
            'credit_units' => fake()->numberBetween(1, 6),
            'is_cbt' => false, // opt in explicitly via ->cbt()
        ];
    }

    /**
     * State: this course runs as CBT.
     */
    public function cbt(): static
    {
        return $this->state(fn () => [
            'is_cbt' => true,
        ]);
    }
}