<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'school_id', 'department_id', 'staff_id', 'name', 'email',
        'password', 'gender', 'is_active', 'role',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_active' => 'boolean',
        'password' => 'hashed',
        'role' => UserRole::class,
    ];

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function cbtTestsCreated(): HasMany
    {
        return $this->hasMany(CbtTest::class, 'created_by');
    }

    public function approvedCourseRegistrations(): HasMany
    {
        return $this->hasMany(CourseRegistration::class, 'approved_by');
    }

    /**
     * Whether this account may be used at all: the user is active and, unless
     * they belong to no school (the Super Admin), so is their school.
     */
    public function hasActiveAccount(): bool
    {
        return $this->is_active !== false
            && ($this->school_id === null || $this->school?->is_active !== false);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        // a deactivated account, or one of a deactivated school, cannot enter any panel
        if (! $this->hasActiveAccount()) {
            return false;
        }

        if ($panel->getId() === 'lumix') {
            return $this->isSuperAdmin();
        }

        if ($panel->getId() === 'admin') {
            return $this->isAdmin();
        }

        if ($panel->getId() === 'staff') {
            // Admin can also work the staff panel's CBTs and course registrations
            // (see CbtTestPolicy and CourseRegistrationSubmissionPolicy).
            return $this->isAdmin() || $this->isExamOfficer();
        }

        return false;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isExamOfficer(): bool
    {
        return $this->role === UserRole::ExamOfficer;
    }
}
