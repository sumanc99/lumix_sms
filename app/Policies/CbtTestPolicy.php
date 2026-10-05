<?php

namespace App\Policies;

use App\Models\CbtTest;
use App\Models\User;

/**
 * An Admin has full run of their own school's CBTs - write, submit, review,
 * approve, close, reopen, download every result sheet - with no separate
 * Lecturer/Exam Officer step required. Lecturers and the Exam Officer keep
 * their own access on top of that, for schools that still use the role split.
 */
class CbtTestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isLecturer() || $user->isExamOfficer();
    }

    public function view(User $user, CbtTest $cbt): bool
    {
        return $this->manages($user, $cbt) || $this->teaches($user, $cbt) || $this->officerSees($user, $cbt);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isLecturer();
    }

    public function update(User $user, CbtTest $cbt): bool
    {
        return ($this->manages($user, $cbt) || $this->teaches($user, $cbt)) && $cbt->status === CbtTest::DRAFT;
    }

    public function delete(User $user, CbtTest $cbt): bool
    {
        return $this->update($user, $cbt);
    }

    public function submit(User $user, CbtTest $cbt): bool
    {
        return $this->update($user, $cbt);
    }

    /**
     * The Admin's one-click shortcut: skips the separate review step, so it's
     * Admin-only even though a Lecturer may submit and an Exam Officer may
     * review each step separately.
     */
    public function submitAndApprove(User $user, CbtTest $cbt): bool
    {
        return $this->manages($user, $cbt) && $cbt->status === CbtTest::DRAFT;
    }

    public function review(User $user, CbtTest $cbt): bool
    {
        return ($user->isAdmin() || $user->isExamOfficer())
            && $cbt->course->school_id === $user->school_id
            && $cbt->status === CbtTest::PENDING_REVIEW;
    }

    public function close(User $user, CbtTest $cbt): bool
    {
        return $cbt->status === CbtTest::LIVE && ($this->manages($user, $cbt) || $this->teaches($user, $cbt) || $this->officerSees($user, $cbt));
    }

    /**
     * The score sheet of a closed CBT: the Admin of the CBT's school (every
     * CBT, not only ones they wrote), the Exam Officer, or a lecturer
     * assigned to that course (in the CBT's own semester).
     */
    public function downloadScores(User $user, CbtTest $cbt): bool
    {
        if ($cbt->status !== CbtTest::CLOSED || $cbt->course->school_id !== $user->school_id) {
            return false;
        }

        return $user->isAdmin()
            || $user->isExamOfficer()
            || ($user->isLecturer() && $cbt->course->lecturersForSession($cbt->academicSession)->where('users.id', $user->id)->exists());
    }

    /**
     * The Admin or Exam Officer of the CBT's own school, and only a closed
     * CBT. A lecturer - even the CBT's author - cannot reopen it.
     */
    public function reopen(User $user, CbtTest $cbt): bool
    {
        return ($user->isAdmin() || $user->isExamOfficer())
            && $cbt->course->school_id === $user->school_id
            && $cbt->status === CbtTest::CLOSED;
    }

    /**
     * An Admin may change a CBT's opening/closing time any time after it
     * leaves draft - most useful right after a reopen, which clears the
     * closing time entirely.
     */
    public function reschedule(User $user, CbtTest $cbt): bool
    {
        return $this->manages($user, $cbt) && $cbt->status !== CbtTest::DRAFT;
    }

    protected function manages(User $user, CbtTest $cbt): bool
    {
        return $user->isAdmin() && $cbt->course->school_id === $user->school_id;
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
