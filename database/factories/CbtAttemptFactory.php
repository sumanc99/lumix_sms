<?php

namespace Database\Factories;

use App\Models\CbtAttempt;
use App\Models\CbtTest;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CbtAttempt>
 */
class CbtAttemptFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cbt_test_id' => CbtTest::factory(),
            'student_id' => Student::factory(),
            'started_at' => null,
            'submitted_at' => null,
            'status' => 'in_progress',
            'score' => null,
        ];
    }
}
