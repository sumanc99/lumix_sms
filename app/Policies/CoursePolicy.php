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
     * - In the staff panel: Super Admin sees everyone; School Admin and Exam
     *   Officer are limited to their own school.
     * - In the student panel: a Student only sees courses they have an
     *   approved registration for.
     */
    public function viewAny(User|Student $user): bool
    {
        if ($user instanceof Student) {
            return true;
        }

        return $user->isSuperAdmin() || $user->isAdmin() || $user->isExamOfficer();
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

        return $course->school_id === $user->school_id && ($user->isAdmin() || $user->isExamOfficer());
    }

    public function create(User|Student $user): bool
    {
        return $user instanceof User && ($user->isSuperAdmin() || $user->isAdmin());
    }

    public function update(User|Student $user, Course $course): bool
    {
        return $this->canManage($user, $course);
    }

    public function delete(User|Student $user, Course $course): bool
    {
        return $this->canManage($user, $course);
    }

    public function deleteAny(User|Student $user): bool
    {
        return $user instanceof User && ($user->isSuperAdmin() || $user->isAdmin());
    }

    /**
     * Attendance and CA sheets: the School Admin or Exam Officer of the
     * course's own school.
     */
    public function generateSheets(User|Student $user, Course $course): bool
    {
        return $user instanceof User
            && $course->school_id === $user->school_id
            && ($user->isAdmin() || $user->isExamOfficer());
    }

    /**
     * Who may create assessments for a course and record or upload its
     * marks, whether CA/test or exam: the School Admin or Exam Officer of
     * the course's own school.
     */
    public function recordResults(User|Student $user, Course $course, string $type): bool
    {
        return $user instanceof User
            && $course->school_id === $user->school_id
            && ($user->isAdmin() || $user->isExamOfficer());
    }

    protected function canManage(User|Student $user, Course $course): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->isAdmin() && $course->school_id === $user->school_id;
    }
}
