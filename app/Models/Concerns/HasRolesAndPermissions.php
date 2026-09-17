<?php

namespace App\Models\Concerns;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Shared role/permission assignment for any authorizable model (User,
 * Student, ...). Pivot tables are named by Eloquent's default convention
 * (e.g. role_user, permission_student), matching the rest of the app.
 */
trait HasRolesAndPermissions
{
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withTimestamps();
    }

    /**
     * Permissions granted directly, bypassing roles.
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class)->withTimestamps();
    }

    public function hasRole(string $role): bool
    {
        return $this->roles()->where('name', $role)->exists();
    }

    /**
     * True if the permission is granted directly, or via any assigned role.
     */
    public function hasPermissionTo(string $permission): bool
    {
        return $this->permissions()->where('name', $permission)->exists()
            || $this->roles()->whereHas('permissions', fn ($query) => $query->where('name', $permission))->exists();
    }
}
