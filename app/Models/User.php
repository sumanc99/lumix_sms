<?php

namespace App\Models;

use App\Models\Concerns\HasRolesAndPermissions;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser
{
    use HasFactory, HasRolesAndPermissions, Notifiable;

    protected $fillable = [
        'school_id', 'department_id', 'staff_id', 'name', 'email',
        'password', 'gender', 'is_active',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'is_active' => 'boolean',
        'password' => 'hashed',
    ];

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    // The department this user heads, if any (inverse of Department::hod)
    public function headedDepartment(): HasOne
    {
        return $this->hasOne(Department::class, 'hod_id');
    }

    // courses this user lectures in the current session (course_user pivot)
    public function coursesTaught(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'course_user')
            ->withTimestamps()
            ->wherePivotIn('academic_session_id', AcademicSession::query()->where('is_current', true)->select('id'));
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
            return $this->isAdmin() || $this->isHod() || $this->isLecturer() || $this->isExamOfficer();
        }

        return false;
    }

    /**
     * The one department an HOD works in, or null for staff who span
     * departments (Exam Officer, Lecturer, Admin).
     */
    public function getSingleDepartmentId(): ?int
    {
        if ($this->isHod() && ! $this->isExamOfficer() && ! $this->isLecturer()) {
            return $this->department_id;
        }

        return null;
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('Super Admin');
    }

    public function isAdmin(): bool
    {
        return $this->hasRole('Admin');
    }

    public function isHod(): bool
    {
        return $this->hasRole('HOD');
    }

    public function isLecturer(): bool
    {
        return $this->hasRole('Lecturer');
    }

    public function isExamOfficer(): bool
    {
        return $this->hasRole('Exam Officer');
    }
}
