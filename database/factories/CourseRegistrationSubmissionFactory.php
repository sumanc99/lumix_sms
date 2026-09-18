<?php

namespace Database\Factories;

use App\Models\AcademicSession;
use App\Models\CourseRegistrationSubmission;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CourseRegistrationSubmission>
 */
class CourseRegistrationSubmissionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'academic_session_id' => AcademicSession::factory(),
            'status' => CourseRegistrationSubmission::DRAFT,
        ];
    }
}
