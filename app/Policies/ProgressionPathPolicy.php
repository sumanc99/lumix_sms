<?php

namespace App\Policies;

use App\Models\ProgressionPath;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ProgressionPathPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    public function view(User $user, ProgressionPath $path): bool
    {
        return $this->belongsToUsersSchool($user, $path);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || $user->isAdmin();
    }

    public function update(User $user, ProgressionPath $path): bool
    {
        return $this->belongsToUsersSchool($user, $path);
    }

    /**
     * A path departments still follow is kept; the database refuses it too.
     */
    public function delete(User $user, ProgressionPath $path): Response
    {
        if (! $this->belongsToUsersSchool($user, $path)) {
            return Response::deny();
        }

        if ($path->departments()->exists()) {
            return Response::deny(ProgressionPath::IN_USE_MESSAGE);
        }

        return Response::allow();
    }

    protected function belongsToUsersSchool(User $user, ProgressionPath $path): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->isAdmin() && $path->school_id === $user->school_id;
    }
}
