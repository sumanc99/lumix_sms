<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A school's results workflow settings. Read them with forSchool(), which
 * gives the defaults when the school never saved any; change them only
 * through UpdateSchoolResultSettings, which records each change.
 */
class SchoolResultSetting extends Model
{
    /**
     * Admin and Exam Officer can both do every step, as agreed for the client.
     */
    public const DEFAULTS = [
        'finalize_roles' => [UserRole::Admin->value, UserRole::ExamOfficer->value],
        'reopen_roles' => [UserRole::Admin->value, UserRole::ExamOfficer->value],
        'warn_same_person' => true,
        'allow_self_approved_fail_to_pass' => false,
    ];

    protected $fillable = ['school_id', 'finalize_roles', 'reopen_roles', 'warn_same_person', 'allow_self_approved_fail_to_pass'];

    protected $casts = [
        'finalize_roles' => 'array',
        'reopen_roles' => 'array',
        'warn_same_person' => 'boolean',
        'allow_self_approved_fail_to_pass' => 'boolean',
    ];

    /**
     * The school's saved settings, or the defaults (not saved) if it has none.
     */
    public static function forSchool(int $schoolId): self
    {
        return static::query()->where('school_id', $schoolId)->first()
            ?? new static(['school_id' => $schoolId, ...self::DEFAULTS]);
    }

    public function canFinalize(User $user): bool
    {
        return $this->allows($this->finalize_roles, $user);
    }

    public function canReopen(User $user): bool
    {
        return $this->allows($this->reopen_roles, $user);
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /**
     * @param  array<int, string>  $roles
     */
    protected function allows(array $roles, User $user): bool
    {
        return $user->school_id === $this->school_id && in_array($user->role?->value, $roles, true);
    }
}
