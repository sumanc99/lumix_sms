<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\User;

class CoursePolicy
{
    /**
     * Courses are read-only in the staff panel: Super Admin sees
     * everyone; Admin is limited to their own school; a Lecturer only
     * sees courses they are assigned to teach; HOD/Exam Officer only see
     * courses at all once granted the `view_courses` permission, and
     * are then limited to their own department (HOD) or school (Exam
     * Officer).
     */
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || $user->isAdmin()
            || $user->isLecturer()
            || (($user->isHod() || $user->isExamOfficer()) && $user->hasPermissionTo('view_courses'));
    }

    public function view(User $user, Course $course): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($course->school_id !== $user->school_id) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isLecturer()) {
            return $user->coursesTaught()->where('courses.id', $course->id)->exists();
        }

        if ($user->isHod() && $user->hasPermissionTo('view_courses')) {
            return $user->department_id !== null && $course->department_id === $user->department_id;
        }

        if ($user->isExamOfficer() && $user->hasPermissionTo('view_courses')) {
            return true;
        }

        return false;
    }
}
