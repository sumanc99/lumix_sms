<?php

namespace Database\Factories;

use App\Models\AcademicSession;
use App\Models\Assessment;
use App\Models\Course;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Assessment>
 */
class AssessmentFactory extends Factory
{
    /**
     * A lecturer-recorded test. The course and session are created in the same school.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'academic_session_id' => fn (array $attributes) => AcademicSession::factory()->create([
                'school_id' => Course::query()->whereKey($attributes['course_id'])->value('school_id'),
            ])->id,
            'title' => 'CA '.fake()->unique()->numberBetween(1, 9999),
            'type' => Assessment::TYPE_TEST,
            'source' => Assessment::SOURCE_LECTURER,
            'max_score' => 20,
            'status' => Assessment::STATUS_OPEN,
        ];
    }

    public function exam(): static
    {
        return $this->state(fn () => ['type' => Assessment::TYPE_EXAM, 'title' => 'Exam', 'max_score' => 70]);
    }

    public function finalized(): static
    {
        return $this->state(fn () => ['status' => Assessment::STATUS_FINALIZED, 'finalized_at' => now()]);
    }
}
