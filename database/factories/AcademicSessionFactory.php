<?php

namespace Database\Factories;

use App\Models\AcademicSession;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AcademicSession>
 */
class AcademicSessionFactory extends Factory
{
    private static int $sequence = 0;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // Unique per call: names are unique per school, and a random year collided now and then.
        $startYear = 3000 + self::$sequence++;
        $semester = fake()->randomElement(['First Semester', 'Second Semester']);

        return [
            'school_id' => School::factory(),
            'name' => "{$startYear}/".($startYear + 1)." - {$semester}",
            'academic_year' => "{$startYear}/".($startYear + 1),
            'starts_on' => null,
            'ends_on' => null,
            'is_current' => false,
        ];
    }

    /**
     * State: the school's currently active session.
     */
    public function current(): static
    {
        return $this->state(fn () => [
            'is_current' => true,
            'starts_on' => now()->subMonth(),
            'ends_on' => now()->addMonths(3),
        ]);
    }
}
