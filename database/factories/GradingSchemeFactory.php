<?php

namespace Database\Factories;

use App\Models\GradingScheme;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GradingScheme>
 */
class GradingSchemeFactory extends Factory
{
    /**
     * Values only, no bands: build a usable scheme with
     * CreateGradingSchemeFromTemplate or SaveGradingScheme instead.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'name' => fake()->unique()->words(3, true),
            'course_total_score' => '100',
            'score_precision' => 0,
            'score_rounding' => 'half_up',
            'max_grade_point' => '5',
            'result_decimals' => 2,
            'result_rounding' => 'half_up',
        ];
    }
}
