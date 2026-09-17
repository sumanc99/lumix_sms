<?php

namespace App\Policies;

use App\Models\Department;
use App\Models\User;

class DepartmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    public function view(User $user, Department $department): bool
    {
        return $this->belongsToUsersSchool($user, $department);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    public function update(User $user, Department $department): bool
    {
        return $this->belongsToUsersSchool($user, $department);
    }

    public function delete(User $user, Department $department): bool
    {
        return $this->belongsToUsersSchool($user, $department);
    }

    public function deleteAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    protected function belongsToUsersSchool(User $user, Department $department): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->isAdmin() && $department->school_id === $user->school_id;
    }
}
