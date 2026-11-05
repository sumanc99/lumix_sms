<?php

namespace App\Policies;

use App\Models\OpeningBalance;
use App\Models\User;

/**
 * Opening balances are imported and corrected by the Admin of the school;
 * the Exam Officer may look at them.
 */
class OpeningBalancePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin() || $user->isExamOfficer();
    }

    public function view(User $user, OpeningBalance $balance): bool
    {
        return $user->isSuperAdmin()
            || (($user->isAdmin() || $user->isExamOfficer()) && $balance->school_id === $user->school_id);
    }

    /**
     * Importing a file.
     */
    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    public function update(User $user, OpeningBalance $balance): bool
    {
        return $user->isSuperAdmin() || ($user->isAdmin() && $balance->school_id === $user->school_id);
    }

    public function delete(User $user, OpeningBalance $balance): bool
    {
        return $this->update($user, $balance);
    }
}
