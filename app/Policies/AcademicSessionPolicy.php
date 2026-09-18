<?php

namespace App\Policies;

use App\Models\AcademicSession;
use App\Models\User;

class AcademicSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    public function view(User $user, AcademicSession $session): bool
    {
        return $this->belongsToUsersSchool($user, $session);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    public function update(User $user, AcademicSession $session): bool
    {
        return $this->belongsToUsersSchool($user, $session);
    }

    public function delete(User $user, AcademicSession $session): bool
    {
        return $this->belongsToUsersSchool($user, $session);
    }

    public function deleteAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    protected function belongsToUsersSchool(User $user, AcademicSession $session): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->isAdmin() && $session->school_id === $user->school_id;
    }
}
