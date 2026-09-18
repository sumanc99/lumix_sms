<?php

namespace App\Policies;

use App\Models\Level;
use App\Models\User;

class LevelPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    public function view(User $user, Level $level): bool
    {
        return $this->belongsToUsersSchool($user, $level);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    public function update(User $user, Level $level): bool
    {
        return $this->belongsToUsersSchool($user, $level);
    }

    public function delete(User $user, Level $level): bool
    {
        return $this->belongsToUsersSchool($user, $level);
    }

    public function deleteAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    protected function belongsToUsersSchool(User $user, Level $level): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->isAdmin() && $level->school_id === $user->school_id;
    }
}
