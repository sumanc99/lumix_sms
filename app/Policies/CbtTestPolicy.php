<?php

namespace App\Policies;

use App\Models\CbtTest;
use App\Models\User;

/**
 * Lecturers write the CBTs of courses they teach and submit them; the Exam
 * Officer sees what has been submitted (never a lecturer's drafts) and
 * approves it or sends it back.
 */
class CbtTestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isLecturer() || $user->isExamOfficer();
    }

    public function view(User $user, CbtTest $cbt): bool
    {
        return $this->teaches($user, $cbt) || $this->officerSees($user, $cbt);
    }

    public function create(User $user): bool
    {
        return $user->isLecturer();
    }

    public function update(User $user, CbtTest $cbt): bool
    {
        return $this->teaches($user, $cbt) && $cbt->status === CbtTest::DRAFT;
    }

    public function delete(User $user, CbtTest $cbt): bool
    {
        return $this->update($user, $cbt);
    }

    public function submit(User $user, CbtTest $cbt): bool
    {
        return $this->update($user, $cbt);
    }

    public function review(User $user, CbtTest $cbt): bool
    {
        return $user->isExamOfficer()
            && $cbt->course->school_id === $user->school_id
            && $cbt->status === CbtTest::PENDING_REVIEW;
    }

    public function close(User $user, CbtTest $cbt): bool
    {
        return $cbt->status === CbtTest::LIVE && ($this->teaches($user, $cbt) || $this->officerSees($user, $cbt));
    }

    /**
     * The score sheet of a closed CBT: a lecturer assigned to that course (in
     * the CBT's own semester), or the Exam Officer of the CBT's school - whoever
     * wrote it.
     */
    public function downloadScores(User $user, CbtTest $cbt): bool
    {
        if ($cbt->status !== CbtTest::CLOSED || $cbt->course->school_id !== $user->school_id) {
            return false;
        }

        return $user->isExamOfficer()
            || ($user->isLecturer() && $cbt->course->lecturersForSession($cbt->academicSession)->where('users.id', $user->id)->exists());
    }

    /**
     * Only the Exam Officer of the CBT's own school, and only a closed CBT. A
     * lecturer - even the CBT's author - cannot reopen it.
     */
    public function reopen(User $user, CbtTest $cbt): bool
    {
        return $user->isExamOfficer()
            && $cbt->course->school_id === $user->school_id
            && $cbt->status === CbtTest::CLOSED;
    }

    protected function teaches(User $user, CbtTest $cbt): bool
    {
        return $user->isLecturer()
            && $cbt->course->school_id === $user->school_id
            && $user->coursesTaught()->where('courses.id', $cbt->course_id)->exists();
    }

    protected function officerSees(User $user, CbtTest $cbt): bool
    {
        return $user->isExamOfficer()
            && $cbt->course->school_id === $user->school_id
            && $cbt->status !== CbtTest::DRAFT;
    }
}
