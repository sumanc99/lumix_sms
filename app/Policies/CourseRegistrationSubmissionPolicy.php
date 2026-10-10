<?php

namespace App\Policies;

use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\User;

/**
 * Course registration review is School Admin's own domain (not the Exam
 * Officer's - it's records/administration, not exams).
 */
class CourseRegistrationSubmissionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, CourseRegistrationSubmission $submission): bool
    {
        return $this->canReview($user, $submission);
    }

    public function approve(User $user, CourseRegistrationSubmission $submission): bool
    {
        return $this->canReview($user, $submission);
    }

    public function reject(User $user, CourseRegistrationSubmission $submission): bool
    {
        return $this->canReview($user, $submission);
    }

    /**
     * Bulk approval of a department's course registrations: the Admin of its school.
     */
    public function bulkApprove(User $user, Department $department): bool
    {
        return $department->school_id === $user->school_id && $user->isAdmin();
    }

    protected function canReview(User $user, CourseRegistrationSubmission $submission): bool
    {
        return $submission->student->school_id === $user->school_id && $user->isAdmin();
    }
}
