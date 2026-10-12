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
 * to a new one), their department's core courses for that level are added to
 * their draft - in the current session, and in its other-semester sibling
 * too if the two are linked by academic_year, so both halves of the year are
 * covered at once. This only allocates; it does not approve, so the list
 * stays editable and the student can still add their own electives before
 * submitting it for review. Only draft or rejected lists are touched; a list
 * already submitted and awaiting review is left as it is. Nothing happens
 * without a signed-in Admin or Exam Officer (e.g. a seeder or factory
 * creating students directly).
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

        if (! Auth::guard('web')->user() instanceof User) {
            return;
        }

        $current = AcademicSession::currentFor($student->school_id);

        if (! $current) {
            return;
        }

        foreach (array_filter([$current, $current->siblingSemester()]) as $session) {
            $this->allocate($student, $session);
        }
    }

    private function allocate(Student $student, AcademicSession $session): void
    {
        $submission = CourseRegistrationSubmission::forStudent($student, $session);

        try {
            $submission->allocateCoreCourses();
        } catch (DomainException) {
            // submitted and awaiting review - leave it for the reviewer
        }
    }
}
