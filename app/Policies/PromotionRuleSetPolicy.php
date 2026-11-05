<?php

namespace App\Policies;

use App\Models\PromotionRuleSet;
use App\Models\User;
use Illuminate\Auth\Access\Response;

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

    /**
     * Kept while any policy version (even a draft) uses it.
     */
    public function delete(User $user, PromotionRuleSet $set): Response
    {
        if (! $this->managesSchool($user, $set)) {
            return Response::deny();
        }

        if ($set->policyVersions()->exists()) {
            return Response::deny('A result policy version uses these promotion rules, so they can\'t be deleted.');
        }

        return Response::allow();
    }

    protected function managesSchool(User $user, PromotionRuleSet $set): bool
    {
        return $user->isSuperAdmin() || ($user->isAdmin() && $set->school_id === $user->school_id);
    }
}
