<?php

namespace Database\Factories;

use App\Models\PromotionRuleSet;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PromotionRuleSet>
 */
class PromotionRuleSetFactory extends Factory
{
    /**
     * A name only, no rules: build a usable set with
     * CreatePromotionRuleSetFromTemplate or SavePromotionRuleSet instead.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'name' => fake()->unique()->words(3, true),
        ];
    }
}
