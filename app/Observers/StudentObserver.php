<?php

namespace App\Observers;

use App\Models\AcademicSession;
use App\Models\CourseRegistrationSubmission;
use App\Models\Student;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\Auth;

/**
 * As soon as a student is given a level (set for the first time, or changed
 * to a new one), their department's core courses for that level are
 * registered and approved for them straight away - in the current session,
 * and in its other-semester sibling too if the two are linked by
 * academic_year, so both halves of the year are covered without a separate
 * "Allocate & approve" run. Only draft or rejected lists are touched; a list
 * already submitted and awaiting review, or with nothing to add, is left as
 * it is. Nothing happens without a signed-in Admin or Exam Officer to credit
 * as the approver (e.g. a seeder or factory creating students directly).
 */
class StudentObserver
{
    public function saved(Student $student): void
    {
        if (blank($student->level) || $student->department_id === null) {
            return;
        }

        if (! $student->wasRecentlyCreated && ! $student->wasChanged('level')) {
            return;
        }

        $approver = Auth::guard('web')->user();

        if (! $approver instanceof User) {
            return;
        }

        $current = AcademicSession::currentFor($student->school_id);

        if (! $current) {
            return;
        }

        foreach (array_filter([$current, $current->siblingSemester()]) as $session) {
            $this->allocate($student, $session, $approver);
        }
    }

    private function allocate(Student $student, AcademicSession $session, User $approver): void
    {
        $submission = CourseRegistrationSubmission::forStudent($student, $session);

        try {
            $submission->allocateAndApproveEligibleCourses($approver);
        } catch (DomainException) {
            // submitted and awaiting review - leave it for the reviewer
        }
    }
}
