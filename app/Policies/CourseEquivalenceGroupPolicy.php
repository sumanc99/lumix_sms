<?php

namespace App\Policies;

use App\Models\CourseEquivalenceGroup;
use App\Models\User;

/**
 * Course equivalences are set up by the Admin of the group's school; the
 * Exam Officer may look at them but not change them.
 */
class CourseEquivalenceGroupPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin() || $user->isExamOfficer();
    }

    public function view(User $user, CourseEquivalenceGroup $group): bool
    {
        return $user->isSuperAdmin()
            || (($user->isAdmin() || $user->isExamOfficer()) && $group->school_id === $user->school_id);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    public function update(User $user, CourseEquivalenceGroup $group): bool
    {
        return $this->managesSchool($user, $group);
    }

    /**
     * Only through ManageCourseEquivalences::delete(), which takes a reason.
     */
    public function delete(User $user, CourseEquivalenceGroup $group): bool
    {
        return $this->managesSchool($user, $group);
    }

    protected function managesSchool(User $user, CourseEquivalenceGroup $group): bool
    {
        return $user->isSuperAdmin() || ($user->isAdmin() && $group->school_id === $user->school_id);
    }
}
