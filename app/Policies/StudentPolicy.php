<?php

namespace App\Policies;

use App\Models\Student;
use App\Models\User;
use Filament\Support\Authorization\DenyResponse;
use Illuminate\Auth\Access\Response;

class StudentPolicy
{
    public const HAS_RESULTS_MESSAGE = 'This student has compiled results, promotion decisions or score adjustments, so they can\'t be deleted. Discard their results first, or set their status instead (e.g. withdrawn).';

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
     * A student with results is kept: the database refuses to delete them,
     * so this says why instead. In a bulk delete, the message counts them.
     */
    public function delete(User $user, Student $student): Response
    {
        if (! (($user->isSuperAdmin() || $user->isAdmin()) && $this->isWithinScope($user, $student))) {
            return Response::deny();
        }

        if ($student->hasResults()) {
            return DenyResponse::make('has_results', fn (int $failureCount, int $totalCount): string => $totalCount === 1
                ? self::HAS_RESULTS_MESSAGE
                : "{$failureCount} of the selected students have compiled results, promotion decisions or score adjustments, so they were not deleted.");
        }

        return Response::allow();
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
