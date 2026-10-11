<?php

// database/factories/FacultyFactory.php

namespace Database\Factories;

use App\Models\Faculty;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

class FacultyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'name' => 'Faculty of '.fake()->unique()->word(),
            'programme_type' => fake()->randomElement(array_keys(Faculty::PROGRAMME_TYPES)),
        ];
    }
}
