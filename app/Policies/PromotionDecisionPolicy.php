<?php

namespace App\Policies;

use App\Models\PromotionDecision;
use App\Models\User;

/**
 * Promotions are worked out, decided and applied by the Admin and the Exam
 * Officer of the school: both can do every step.
 */
class PromotionDecisionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin() || $user->isExamOfficer();
    }

    public function view(User $user, PromotionDecision $decision): bool
    {
        return $user->isSuperAdmin() || (($user->isAdmin() || $user->isExamOfficer()) && $decision->school_id === $user->school_id);
    }

    /**
     * Working out a year's promotions.
     */
    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isExamOfficer();
    }

    /**
     * Approving, rejecting and applying.
     */
    public function update(User $user, PromotionDecision $decision): bool
    {
        return ($user->isAdmin() || $user->isExamOfficer()) && $decision->school_id === $user->school_id;
    }
}
