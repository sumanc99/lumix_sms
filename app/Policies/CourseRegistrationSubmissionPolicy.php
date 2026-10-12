<?php

namespace App\Policies;

use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\User;

/**
 * Course registration review: the School Admin or Exam Officer of the
 * student's own school.
 */
class CourseRegistrationSubmissionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isExamOfficer();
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
     * Bulk approval of a department's course registrations: the Admin or
     * Exam Officer of its school.
     */
    public function bulkApprove(User $user, Department $department): bool
    {
        return $department->school_id === $user->school_id && ($user->isAdmin() || $user->isExamOfficer());
    }

    /**
     * Bulk approval across a whole faculty's departments: the Admin or Exam
     * Officer of its school.
     */
    public function bulkApproveFaculty(User $user, Faculty $faculty): bool
    {
        return $faculty->school_id === $user->school_id && ($user->isAdmin() || $user->isExamOfficer());
    }

    protected function canReview(User $user, CourseRegistrationSubmission $submission): bool
    {
        return $submission->student->school_id === $user->school_id && ($user->isAdmin() || $user->isExamOfficer());
    }
}
