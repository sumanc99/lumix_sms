<?php

// database/factories/DepartmentFactory.php

namespace Database\Factories;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

class DepartmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'faculty_id' => fn (array $attributes) => Faculty::factory()->create(['school_id' => $attributes['school_id']])->id,
            'name' => fake()->unique()->word().' Department',
            'code' => strtoupper(fake()->unique()->lexify('???')),
            'programme_type' => fn (array $attributes) => Faculty::find($attributes['faculty_id'])?->programme_type
                ?? fake()->randomElement(array_keys(Department::PROGRAMME_TYPES)),
        ];
    }
}
