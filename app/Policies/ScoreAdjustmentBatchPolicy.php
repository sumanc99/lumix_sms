<?php

namespace App\Policies;

use App\Models\ScoreAdjustmentBatch;
use App\Models\User;

/**
 * Score adjustments are asked for and decided by the Admin and the Exam
 * Officer of the school. Whether one person may approve their own fail→pass
 * change is checked by ManageScoreAdjustments, not here.
 */
class ScoreAdjustmentBatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin() || $user->isExamOfficer();
    }

    public function view(User $user, ScoreAdjustmentBatch $batch): bool
    {
        return $user->isSuperAdmin() || (($user->isAdmin() || $user->isExamOfficer()) && $batch->school_id === $user->school_id);
    }

    /**
     * Asking for a correction or a moderation.
     */
    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isExamOfficer();
    }

    /**
     * Approving or rejecting.
     */
    public function update(User $user, ScoreAdjustmentBatch $batch): bool
    {
        return ($user->isAdmin() || $user->isExamOfficer()) && $batch->school_id === $user->school_id;
    }
}
