<?php

namespace App\Policies;

use App\Models\CbtTest;
use App\Models\User;

/**
 * A School Admin or Exam Officer has full run of their own school's CBTs -
 * write, publish, close, reopen, download every result sheet. No separate
 * author/reviewer split: either role may do any of it.
 */
class CbtTestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isExamOfficer();
    }

    public function view(User $user, CbtTest $cbt): bool
    {
        return $this->staffOf($user, $cbt);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isExamOfficer();
    }

    public function update(User $user, CbtTest $cbt): bool
    {
        return $this->staffOf($user, $cbt) && $cbt->status === CbtTest::DRAFT;
    }

    public function delete(User $user, CbtTest $cbt): bool
    {
        return $this->update($user, $cbt);
    }

    /**
     * Publishes a draft straight to live - no separate review step.
     */
    public function publish(User $user, CbtTest $cbt): bool
    {
        return $this->staffOf($user, $cbt) && $cbt->status === CbtTest::DRAFT;
    }

    public function close(User $user, CbtTest $cbt): bool
    {
        return $cbt->status === CbtTest::LIVE && $this->staffOf($user, $cbt);
    }

    /**
     * The score sheet of a closed CBT: the School Admin or Exam Officer of
     * the CBT's own school.
     */
    public function downloadScores(User $user, CbtTest $cbt): bool
    {
        return $cbt->status === CbtTest::CLOSED && $this->staffOf($user, $cbt);
    }

    /**
     * The School Admin or Exam Officer of the CBT's own school, and only a
     * closed CBT.
     */
    public function reopen(User $user, CbtTest $cbt): bool
    {
        return $cbt->status === CbtTest::CLOSED && $this->staffOf($user, $cbt);
    }

    /**
     * Lets a School Admin or Exam Officer change a CBT's opening/closing time
     * any time after it leaves draft - most useful right after a reopen,
     * which clears the closing time entirely.
     */
    public function reschedule(User $user, CbtTest $cbt): bool
    {
        return $this->staffOf($user, $cbt) && $cbt->status !== CbtTest::DRAFT;
    }

    protected function staffOf(User $user, CbtTest $cbt): bool
    {
        return ($user->isAdmin() || $user->isExamOfficer()) && $cbt->course->school_id === $user->school_id;
    }
}
