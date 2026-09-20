<?php

namespace App\Policies;

use App\Models\Assessment;
use App\Models\User;

class AssessmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isLecturer() || $user->isExamOfficer() || $user->isHod();
    }

    public function view(User $user, Assessment $assessment): bool
    {
        return $user->can('recordResults', [$assessment->course, $assessment->type]);
    }

    /**
     * Whether the user may create some assessment; the type is checked against
     * the course when it is chosen.
     */
    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    /**
     * Lecturer-recorded, still open, and the user may record marks of that type
     * for the course. CBT assessments are managed by their CBT.
     */
    public function update(User $user, Assessment $assessment): bool
    {
        return ! $assessment->isCbt()
            && ! $assessment->isFinalized()
            && $user->can('recordResults', [$assessment->course, $assessment->type]);
    }

    public function delete(User $user, Assessment $assessment): bool
    {
        return $this->update($user, $assessment) && ! $assessment->results()->exists();
    }
}
