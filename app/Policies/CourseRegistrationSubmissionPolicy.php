<?php

namespace App\Policies;

use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\User;

class CourseRegistrationSubmissionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isHod() || $user->isAdmin();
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
     * Bulk approval of a department's course registrations: the HOD of that
     * department, or the Admin of its school (so this works with no HOD).
     */
    public function bulkApprove(User $user, Department $department): bool
    {
        if ($department->school_id !== $user->school_id) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        return $user->isHod()
            && $user->department_id !== null
            && $department->id === $user->department_id;
    }

    /**
     * The HOD of the student's department reviews the list; an Admin of the
     * student's school can step in as a fallback.
     */
    protected function canReview(User $user, CourseRegistrationSubmission $submission): bool
    {
        $student = $submission->student;

        if ($student->school_id !== $user->school_id) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        return $user->isHod()
            && $user->department_id !== null
            && $student->department_id === $user->department_id;
    }
}
