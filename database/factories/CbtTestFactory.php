<?php

// database/factories/CbtTestFactory.php

namespace Database\Factories;

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class CbtTestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'academic_session_id' => fn (array $attributes) => AcademicSession::factory()->create([
                'school_id' => Course::query()->whereKey($attributes['course_id'])->value('school_id'),
            ])->id,
            'created_by' => User::factory(),
            'title' => fake()->sentence(4),
            'type' => 'test',
            'duration_minutes' => fake()->randomElement([30, 45, 60, 90]),
            'starts_at' => null,
            'ends_at' => null,
            'status' => 'draft',
        ];
    }

    /**
     * State: test is live and open for attempts, with a start/end window.
     */
    public function live(): static
    {
        return $this->state(fn () => [
            'status' => 'live',
            'starts_at' => now(),
            'ends_at' => now()->addMinutes($this->faker->randomElement([30, 45, 60, 90])),
        ]);
    }

    /**
     * State: test has ended.
     */
    public function closed(): static
    {
        return $this->state(fn () => [
            'status' => 'closed',
            'starts_at' => now()->subHours(2),
            'ends_at' => now()->subHour(),
        ]);
    }
}
