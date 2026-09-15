<?php
// database/factories/CourseRegistrationFactory.php

namespace Database\Factories;

use App\Models\Course;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

class CourseRegistrationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'course_id' => Course::factory(),
            'academic_session' => '2025/2026 - First Semester',
            'status' => 'pending',
            'approved_by' => null,
            'approved_at' => null,
        ];
    }

    /**
     * State: approved registration (simulates the HOD action).
     * Pass the approving user explicitly, e.g.:
     *   CourseRegistration::factory()->approved($hod)->create();
     */
    public function approved(?\App\Models\User $approver = null): static
    {
        return $this->state(fn () => [
            'status' => 'approved',
            'approved_by' => $approver?->id ?? \App\Models\User::factory(),
            'approved_at' => now(),
        ]);
    }

    /**
     * State: rejected registration.
     */
    public function rejected(): static
    {
        return $this->state(fn () => [
            'status' => 'rejected',
            'approved_at' => now(),
        ]);
    }
}