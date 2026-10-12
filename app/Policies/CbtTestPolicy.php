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
     * The School Admin or Exam Officer of the CBT's own school, only a closed
     * CBT, and only while its temporary data has not already been deleted -
     * once that has happened there are no questions left to reopen into.
     */
    public function reopen(User $user, CbtTest $cbt): bool
    {
        return $cbt->status === CbtTest::CLOSED && ! $cbt->isDataPurged() && $this->staffOf($user, $cbt);
    }

    /**
     * Regenerating the PIN of a live CBT: the School Admin or Exam Officer of
     * its own school.
     */
    public function managePin(User $user, CbtTest $cbt): bool
    {
        return $cbt->status === CbtTest::LIVE && $this->staffOf($user, $cbt);
    }

    /**
     * Granting a retake: the School Admin or Exam Officer of the CBT's own
     * school, and only while it is still live (reopen it first otherwise).
     */
    public function allowRetake(User $user, CbtTest $cbt): bool
    {
        return $cbt->status === CbtTest::LIVE && $this->staffOf($user, $cbt);
    }

    /**
     * The permanent exam report PDF: the School Admin or Exam Officer of the
     * CBT's own school, once it has actually been generated.
     */
    public function downloadReport(User $user, CbtTest $cbt): bool
    {
        return $cbt->report_path !== null && $this->staffOf($user, $cbt);
    }

    /**
     * Retrying report generation and cleanup after closing didn't finish the
     * job: the School Admin or Exam Officer of the CBT's own school, only
     * once it is closed and only until cleanup actually succeeds.
     */
    public function retryCleanup(User $user, CbtTest $cbt): bool
    {
        return $cbt->status === CbtTest::CLOSED && ! $cbt->isDataPurged() && $this->staffOf($user, $cbt);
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
