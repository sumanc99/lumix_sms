<?php

namespace App\Policies;

use App\Models\ResultPolicy;
use App\Models\ResultPolicyVersion;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Result policies are set up by the Admin of the policy's school; the Exam
 * Officer may look at them but not change them.
 */
class ResultPolicyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin() || $user->isExamOfficer();
    }

    public function view(User $user, ResultPolicy $policy): bool
    {
        return $user->isSuperAdmin()
            || (($user->isAdmin() || $user->isExamOfficer()) && $policy->school_id === $user->school_id);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    public function update(User $user, ResultPolicy $policy): bool
    {
        return $this->managesSchool($user, $policy);
    }

    /**
     * A policy with a version that is or was in force is kept: results were
     * worked out with it.
     */
    public function delete(User $user, ResultPolicy $policy): Response
    {
        if (! $this->managesSchool($user, $policy)) {
            return Response::deny();
        }

        if ($policy->versions()->where('status', '!=', ResultPolicyVersion::DRAFT)->exists()) {
            return Response::deny('This policy has been in force, so it can\'t be deleted.');
        }

        return Response::allow();
    }

    protected function managesSchool(User $user, ResultPolicy $policy): bool
    {
        return $user->isSuperAdmin() || ($user->isAdmin() && $policy->school_id === $user->school_id);
    }
}
