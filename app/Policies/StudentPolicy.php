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

    /**
     * Registering new students is School Admin's job, not the Exam
     * Officer's - the Exam Officer's student management is view + update
     * only (exam-related data on existing records).
     */
    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    public function update(User $user, Student $student): bool
    {
        return $this->isWithinScope($user, $student);
    }

    /**
     * Deleting a student record is School Admin's job, not the Exam Officer's.
     */
    public function delete(User $user, Student $student): bool
    {
        return ($user->isSuperAdmin() || $user->isAdmin()) && $this->isWithinScope($user, $student);
    }

    public function deleteAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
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
