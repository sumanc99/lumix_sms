<?php

namespace App\Policies;

use App\Models\Student;
use App\Models\User;

class StudentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || $user->isAdmin()
            || $user->isHod()
            || $user->isLecturer()
            || $user->isExamOfficer();
    }

    public function view(User $user, Student $student): bool
    {
        return $this->isWithinScope($user, $student);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin()
            || $user->isAdmin()
            || $this->hasStaffManagePermission($user);
    }

    public function update(User $user, Student $student): bool
    {
        if ($user->isSuperAdmin() || $user->isAdmin()) {
            return $this->isWithinScope($user, $student);
        }

        return $this->hasStaffManagePermission($user) && $this->isWithinScope($user, $student);
    }

    public function delete(User $user, Student $student): bool
    {
        return $this->update($user, $student);
    }

    public function deleteAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || $user->isAdmin()
            || $this->hasStaffManagePermission($user);
    }

    /**
     * Whether the given staff role has been granted permission to
     * create/update/delete students, on top of the read-only visibility
     * their role gives them by default. Lecturers are excluded: their
     * relationship to a student is derived from course registrations,
     * not administrative record-keeping.
     */
    protected function hasStaffManagePermission(User $user): bool
    {
        return ($user->isHod() || $user->isExamOfficer())
            && $user->hasPermissionTo('manage_students');
    }

    /**
     * Read-boundary check: Super Admin sees everyone; Admin and Exam
     * Officer are limited to their own school; HOD is limited to their
     * own department; Lecturer is limited to students registered (with
     * an approved registration) on a course they teach.
     */
    protected function isWithinScope(User $user, Student $student): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($student->school_id !== $user->school_id) {
            return false;
        }

        if ($user->isAdmin() || $user->isExamOfficer()) {
            return true;
        }

        if ($user->isHod()) {
            return $user->department_id !== null && $student->department_id === $user->department_id;
        }

        if ($user->isLecturer()) {
            $courseIds = $user->coursesTaught()->pluck('courses.id');

            return $student->courseRegistrations()
                ->where('status', 'approved')
                ->whereIn('course_id', $courseIds)
                ->exists();
        }

        return false;
    }
}
