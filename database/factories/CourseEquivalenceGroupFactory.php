<?php

namespace Database\Factories;

use App\Models\CourseEquivalenceGroup;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseEquivalenceGroup>
 */
class CourseEquivalenceGroupFactory extends Factory
{
    /**
     * No courses: build a real group with ManageCourseEquivalences::create().
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'programme_type' => 'degree',
            'name' => fake()->unique()->words(3, true),
            'reason' => 'Same course taught in each department.',
        ];
    }
}
