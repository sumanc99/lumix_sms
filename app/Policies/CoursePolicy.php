<?php

namespace App\Policies;

use App\Models\Assessment;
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
            return $user->department_id !== null && $this->isOwnOrSharedWithDepartment($course, $user->department_id);
        }

        if ($user->isExamOfficer() && $user->hasPermissionTo('view_courses')) {
            return true;
        }

        return false;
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
     * Admins manage courses of their school; an HOD who has been granted
     * `assign_courses` may assign lecturers to their own department's courses.
     */
    public function assignLecturers(User|Student $user, Course $course): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        if ($this->canManage($user, $course)) {
            return true;
        }

        return $user->isHod()
            && $user->hasPermissionTo('assign_courses')
            && $course->school_id === $user->school_id
            && $user->department_id !== null
            && $course->department_id === $user->department_id;
    }

    /**
     * Attendance and CA sheets: only a Lecturer who is assigned to teach the
     * course in the current session (any one of several lecturers on it).
     */
    public function generateSheets(User|Student $user, Course $course): bool
    {
        return $user instanceof User
            && $user->isLecturer()
            && $course->school_id === $user->school_id
            && $user->coursesTaught()->where('courses.id', $course->id)->exists();
    }

    /**
     * Who may create assessments for a course and record or upload its marks.
     * Tests / CA: a Lecturer assigned to the course in the current session.
     * Exams recorded by hand: the Exam Officer of the school, or the HOD of the
     * course's own department.
     */
    public function recordResults(User|Student $user, Course $course, string $type): bool
    {
        if (! $user instanceof User || $course->school_id !== $user->school_id) {
            return false;
        }

        if ($type === Assessment::TYPE_TEST) {
            return $this->generateSheets($user, $course);
        }

        return $user->isExamOfficer()
            || ($user->isHod() && $user->department_id !== null && $course->department_id === $user->department_id);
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

    /**
     * The HOD's own department course, or a shared elective open to their department.
     */
    protected function isOwnOrSharedWithDepartment(Course $course, int $departmentId): bool
    {
        if ($course->department_id !== null) {
            return $course->department_id === $departmentId;
        }

        return Course::query()
            ->whereKey($course->getKey())
            ->whereNull('department_id')
            ->availableToDepartment($departmentId)
            ->exists();
    }
}
