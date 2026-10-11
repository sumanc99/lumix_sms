<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Validation\Rules\Unique;

class Faculty extends Model
{
    use HasFactory;

    /**
     * A faculty's programme section, keyed by the value stored on programme_type.
     */
    public const PROGRAMME_TYPES = [
        'degree' => 'Degree',
        'diploma' => 'Diploma',
    ];

    protected $fillable = ['school_id', 'name', 'programme_type'];

    /**
     * A faculty's name only has to be unique within its own school and
     * programme, so "Faculty of Science" can exist as both a Degree and a
     * Diploma faculty.
     */
    public static function scopeNameUniqueRule(Unique $rule, int|string|null $schoolId, ?string $programmeType): Unique
    {
        return $rule
            ->where('school_id', $schoolId)
            ->where('programme_type', $programmeType);
    }

    /**
     * "Faculty of Science (Degree)" — lets a faculty be told apart from a
     * same-named one that teaches the other programme, wherever it's picked
     * from a list.
     */
    public function labelWithProgramme(): string
    {
        return "{$this->name} (".(self::PROGRAMME_TYPES[$this->programme_type] ?? 'No programme set').')';
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    public function students(): HasManyThrough
    {
        return $this->hasManyThrough(Student::class, Department::class, 'faculty_id', 'department_id');
    }

    public function courses(): HasManyThrough
    {
        return $this->hasManyThrough(Course::class, Department::class, 'faculty_id', 'department_id');
    }

    // staff
    public function staff(): HasManyThrough
    {
        return $this->hasManyThrough(User::class, Department::class, 'faculty_id', 'department_id');
    }
}
