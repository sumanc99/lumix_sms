<?php

namespace Database\Factories;

use App\Models\Assessment;
use App\Models\AssessmentResult;
use App\Models\CourseRegistration;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentResult>
 */
class AssessmentResultFactory extends Factory
{
    /**
     * A mark for an approved registration on the assessment's course and session.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'assessment_id' => Assessment::factory(),
            'course_registration_id' => fn (array $attributes) => CourseRegistration::factory()->approved()->create([
                'course_id' => Assessment::query()->find($attributes['assessment_id'])->course_id,
                'academic_session_id' => Assessment::query()->find($attributes['assessment_id'])->academic_session_id,
            ])->id,
            'student_id' => fn (array $attributes) => CourseRegistration::query()->find($attributes['course_registration_id'])->student_id,
            'course_id' => fn (array $attributes) => Assessment::query()->find($attributes['assessment_id'])->course_id,
            'academic_session_id' => fn (array $attributes) => Assessment::query()->find($attributes['assessment_id'])->academic_session_id,
            'score' => fake()->numberBetween(0, 20),
            'status' => AssessmentResult::RECORDED,
            'recorded_at' => now(),
        ];
    }
}
