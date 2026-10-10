<?php

namespace App\Policies;

use App\Models\Student;
use App\Models\User;

class StudentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin() || $user->isExamOfficer();
    }

    public function view(User $user, Student $student): bool
    {
        return $this->isWithinScope($user, $student);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin() || $user->isExamOfficer();
    }

    public function update(User $user, Student $student): bool
    {
        return $this->isWithinScope($user, $student);
    }

    public function delete(User $user, Student $student): bool
    {
        return $this->update($user, $student);
    }

    public function deleteAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin() || $user->isExamOfficer();
    }

    /**
     * Read-boundary check: Super Admin sees everyone; School Admin and Exam
     * Officer are limited to their own school.
     */
    protected function isWithinScope(User $user, Student $student): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $student->school_id === $user->school_id && ($user->isAdmin() || $user->isExamOfficer());
    }
}
