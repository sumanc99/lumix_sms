<?php

namespace App\Policies;

use App\Models\PromotionRuleSet;
use App\Models\User;

/**
 * Promotion rule sets are set up by the Admin of the set's school; the Exam
 * Officer may look at them but not change them.
 */
class PromotionRuleSetPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin() || $user->isExamOfficer();
    }

    public function view(User $user, PromotionRuleSet $set): bool
    {
        return $user->isSuperAdmin()
            || (($user->isAdmin() || $user->isExamOfficer()) && $set->school_id === $user->school_id);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    public function update(User $user, PromotionRuleSet $set): bool
    {
        return $this->managesSchool($user, $set);
    }

    public function delete(User $user, PromotionRuleSet $set): bool
    {
        return $this->managesSchool($user, $set);
    }

    protected function managesSchool(User $user, PromotionRuleSet $set): bool
    {
        return $user->isSuperAdmin() || ($user->isAdmin() && $set->school_id === $user->school_id);
    }
}
