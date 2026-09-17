<?php

namespace App\Policies;

use App\Models\Student;
use App\Models\User;

class StudentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    public function view(User $user, Student $student): bool
    {
        return $this->belongsToUsersSchool($user, $student);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    public function update(User $user, Student $student): bool
    {
        return $this->belongsToUsersSchool($user, $student);
    }

    public function delete(User $user, Student $student): bool
    {
        return $this->belongsToUsersSchool($user, $student);
    }

    public function deleteAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    protected function belongsToUsersSchool(User $user, Student $student): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->isAdmin() && $student->school_id === $user->school_id;
    }
}
