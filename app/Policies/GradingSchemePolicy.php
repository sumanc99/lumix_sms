<?php

namespace App\Policies;

use App\Models\GradingScheme;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Grading schemes are set up by the Admin of the scheme's school; the Exam
 * Officer may look at them but not change them.
 */
class GradingSchemePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin() || $user->isExamOfficer();
    }

    public function view(User $user, GradingScheme $scheme): bool
    {
        return $user->isSuperAdmin()
            || (($user->isAdmin() || $user->isExamOfficer()) && $scheme->school_id === $user->school_id);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    public function update(User $user, GradingScheme $scheme): bool
    {
        return $this->managesSchool($user, $scheme);
    }

    /**
     * Kept while any policy version (even a draft) uses it.
     */
    public function delete(User $user, GradingScheme $scheme): Response
    {
        if (! $this->managesSchool($user, $scheme)) {
            return Response::deny();
        }

        if ($scheme->policyVersions()->exists()) {
            return Response::deny('A result policy version uses this grading scheme, so it can\'t be deleted.');
        }

        return Response::allow();
    }

    protected function managesSchool(User $user, GradingScheme $scheme): bool
    {
        return $user->isSuperAdmin() || ($user->isAdmin() && $scheme->school_id === $user->school_id);
    }
}
