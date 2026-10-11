<?php

namespace App\Models;

use App\Observers\StudentObserver;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Validation\Rules\Unique;

#[ObservedBy(StudentObserver::class)]
class Student extends Authenticatable implements FilamentUser
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'school_id', 'department_id', 'matric_number', 'name',
        'email', 'password', 'level',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    protected static function booted(): void
    {
        // The faculty is always the department's faculty, so it is derived
        // here rather than accepted from input.
        static::saving(function (Student $student): void {
            if ($student->department_id !== null && ($student->isDirty('department_id') || $student->faculty_id === null)) {
                $student->faculty_id = Department::query()->whereKey($student->department_id)->value('faculty_id');
            }
        });
    }

    /**
     * Narrows a "unique matric_number" rule to one school + faculty + department.
     * The faculty comes from the department, never from request input.
     */
    public static function scopeMatricNumberRule(Unique $rule, int|string|null $schoolId, int|string|null $departmentId): Unique
    {
        return $rule
            ->where('school_id', $schoolId)
            ->where('faculty_id', Department::query()->whereKey($departmentId)->value('faculty_id'))
            ->where('department_id', $departmentId);
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function courseRegistrations(): HasMany
    {
        return $this->hasMany(CourseRegistration::class);
    }

    public function courseRegistrationSubmissions(): HasMany
    {
        return $this->hasMany(CourseRegistrationSubmission::class);
    }

    public function cbtAttempts(): HasMany
    {
        return $this->hasMany(CbtAttempt::class);
    }

    /**
     * A student may be used only while their school is active.
     */
    public function hasActiveAccount(): bool
    {
        return $this->school?->is_active !== false;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'student' && $this->hasActiveAccount();
    }
}
