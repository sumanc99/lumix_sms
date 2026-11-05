<?php

namespace App\Policies;

use App\Models\ResultCompilation;
use App\Models\User;

/**
 * Results are compiled, and looked at, by the Admin and the Exam Officer of
 * the school: both can do every step.
 */
class ResultCompilationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin() || $user->isExamOfficer();
    }

    public function view(User $user, ResultCompilation $batch): bool
    {
        return $user->isSuperAdmin() || (($user->isAdmin() || $user->isExamOfficer()) && $batch->school_id === $user->school_id);
    }

    /**
     * Compiling a batch.
     */
    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isExamOfficer();
    }

    public function update(User $user, ResultCompilation $batch): bool
    {
        return ($user->isAdmin() || $user->isExamOfficer()) && $batch->school_id === $user->school_id;
    }
}
