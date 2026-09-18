<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Level extends Model
{
    use HasFactory;

    protected $fillable = ['school_id', 'code', 'name', 'sort_order'];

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
     * A level cannot be deleted while students or courses still use it.
     */
    public function isInUse(): bool
    {
        return $this->hasStudents() || $this->hasCourses();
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
