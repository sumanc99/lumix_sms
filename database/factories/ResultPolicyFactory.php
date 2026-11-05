<?php

namespace Database\Factories;

use App\Models\ResultPolicy;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResultPolicy>
 */
class ResultPolicyFactory extends Factory
{
    /**
     * The school default; use programme_type for a Degree or Diploma policy.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'programme_type' => null,
        ];
    }
}
