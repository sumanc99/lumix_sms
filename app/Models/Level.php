<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Level extends Model
{
    use HasFactory;

    /**
     * A level's programme section, keyed by the value stored on programme_type.
     * Degree and Diploma levels are never ranked against each other.
     */
    public const PROGRAMME_TYPES = [
        'degree' => 'Degree',
        'diploma' => 'Diploma',
    ];

    public const PROGRAMME_TYPE_IN_USE_MESSAGE = 'Students, courses, course registrations or progression paths already use this level, so its programme type can no longer be changed. Changing it would move their records into the other programme.';

    protected $fillable = ['school_id', 'code', 'name', 'programme_type', 'sort_order'];

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /**
     * Students are linked by matching students.level to this level's code,
     * within the level's own school.
     */
    public function hasStudents(): bool
    {
        return Student::query()
            ->where('school_id', $this->school_id)
            ->where('level', $this->code)
            ->exists();
    }

    public function hasCourses(): bool
    {
        return Course::query()
            ->where('school_id', $this->school_id)
            ->where('level_code', $this->code)
            ->exists();
    }

    /**
     * Registrations keep the level codes they were made at, for both the
     * student and the course, so either one counts.
     */
    public function hasRegistrations(): bool
    {
        return CourseRegistration::query()
            ->whereIn('student_id', Student::query()->select('id')->where('school_id', $this->school_id))
            ->where(fn (Builder $query) => $query->where('student_level_code', $this->code)->orWhere('course_level_code', $this->code))
            ->exists();
    }

    public function isOnProgressionPath(): bool
    {
        return ProgressionPathLevel::query()
            ->where('school_id', $this->school_id)
            ->where('level_code', $this->code)
            ->exists();
    }

    /**
     * A level cannot be deleted, nor its programme type changed, while
     * students, courses, registrations or progression paths still use it.
     */
    public function isInUse(): bool
    {
        return $this->hasStudents() || $this->hasCourses() || $this->hasRegistrations() || $this->isOnProgressionPath();
    }

    /**
     * Setting an empty programme type, or keeping the same one, is always
     * allowed; replacing one is only allowed while nothing uses the level.
     */
    public function canChangeProgrammeTypeTo(string $programmeType): bool
    {
        return blank($this->getOriginal('programme_type'))
            || $this->getOriginal('programme_type') === $programmeType
            || ! $this->isInUse();
    }

    /**
     * A school's level codes mapped to their order, for one programme type
     * only, so "lower level" never compares a Degree level with a Diploma one.
     *
     * @return array<string, int>
     */
    public static function ranksForProgramme(int $schoolId, ?string $programmeType): array
    {
        if (blank($programmeType)) {
            return [];
        }

        return static::query()
            ->where('school_id', $schoolId)
            ->where('programme_type', $programmeType)
            ->pluck('sort_order', 'code')
            ->map(fn ($order): int => (int) $order)
            ->all();
    }

    /**
     * A school's level display names keyed by code, in display order.
     *
     * @return array<string, string>
     */
    public static function optionsForSchool(?int $schoolId): array
    {
        return static::query()
            ->where('school_id', $schoolId)
            ->orderBy('sort_order')
            ->pluck('name', 'code')
            ->all();
    }
}
