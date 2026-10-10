<?php

// database/factories/CourseRegistrationFactory.php

namespace Database\Factories;

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class CourseRegistrationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'course_id' => Course::factory(),
            'academic_session_id' => AcademicSession::factory(),
            'status' => 'pending',
            'approved_by' => null,
            'approved_at' => null,
        ];
    }

    /**
     * State: approved registration (simulates the Admin's review action).
     * Pass the approving user explicitly, e.g.:
     *   CourseRegistration::factory()->approved($admin)->create();
     */
    public function approved(?User $approver = null): static
    {
        return $this->state(fn () => [
            'status' => 'approved',
            'approved_by' => $approver?->id ?? User::factory(),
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
