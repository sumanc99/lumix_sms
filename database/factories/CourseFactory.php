<?php

// database/factories/CourseFactory.php

namespace Database\Factories;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

class CourseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'school_id' => School::factory(),
            'department_id' => fn (array $attributes) => Department::factory()->create(['school_id' => $attributes['school_id']])->id,
            'code' => strtoupper(fake()->unique()->lexify('???')).fake()->numberBetween(100, 499),
            'title' => fake()->sentence(3),
            'credit_units' => fake()->numberBetween(1, 6),
            'level_code' => null, // must be an existing level of the course's school
            'semester' => null,
            'is_elective' => false,
            'is_cbt' => false, // opt in explicitly via ->cbt()
        ];
    }

    /**
     * State: this course runs as CBT.
     */
    public function cbt(): static
    {
        return $this->state(fn () => [
            'is_cbt' => true,
        ]);
    }

    /**
     * State: an elective shared inside one faculty (no owning department).
     * List the departments allowed to take it with setEligibleDepartments().
     */
    public function facultyElective(?Faculty $faculty = null): static
    {
        return $this->state(fn (array $attributes) => [
            'department_id' => null,
            'faculty_id' => $faculty?->id ?? Faculty::factory()->create(['school_id' => $attributes['school_id']])->id,
            'is_elective' => true,
        ]);
    }

    /**
     * State: an elective open across the whole school.
     */
    public function schoolElective(): static
    {
        return $this->state(fn () => [
            'department_id' => null,
            'faculty_id' => null,
            'is_elective' => true,
        ]);
    }
}
