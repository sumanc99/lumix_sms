<?php

namespace App\Policies;

use App\Models\Faculty;
use App\Models\User;

class FacultyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    public function view(User $user, Faculty $faculty): bool
    {
        return $this->belongsToUsersSchool($user, $faculty);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    public function update(User $user, Faculty $faculty): bool
    {
        return $this->belongsToUsersSchool($user, $faculty);
    }

    public function delete(User $user, Faculty $faculty): bool
    {
        return $this->belongsToUsersSchool($user, $faculty);
    }

    public function deleteAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    protected function belongsToUsersSchool(User $user, Faculty $faculty): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->isAdmin() && $faculty->school_id === $user->school_id;
    }
}
