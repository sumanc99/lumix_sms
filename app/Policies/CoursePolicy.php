<?php

namespace App\Policies;

use App\Models\Course;
use App\Models\Student;
use App\Models\User;

class CoursePolicy
{
    /**
     * Courses are read-only everywhere they're exposed:
     *
     * - In the staff panel: Super Admin sees everyone; Admin is limited to
     *   their own school; a Lecturer only sees courses they are assigned
     *   to teach; HOD/Exam Officer only see courses at all once granted
     *   the `view_courses` permission, and are then limited to their own
     *   department (HOD) or school (Exam Officer).
     * - In the student panel: a Student only sees courses they have an
     *   approved registration for.
     */
    public function viewAny(User|Student $user): bool
    {
        if ($user instanceof Student) {
            return true;
        }

        return $user->isSuperAdmin()
            || $user->isAdmin()
            || $user->isLecturer()
            || (($user->isHod() || $user->isExamOfficer()) && $user->hasPermissionTo('view_courses'));
    }

    public function view(User|Student $user, Course $course): bool
    {
        if ($user instanceof Student) {
            return $user->courseRegistrations()
                ->where('course_id', $course->id)
                ->where('status', 'approved')
                ->exists();
        }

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
