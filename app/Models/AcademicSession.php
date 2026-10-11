<?php

namespace App\Models;

use Database\Factories\AcademicSessionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicSession extends Model
{
    /** @use HasFactory<AcademicSessionFactory> */
    use HasFactory;

    protected $fillable = [
        'school_id',
        'name',
        'academic_year',
        'semester',
        'starts_on',
        'ends_on',
        'is_current',
    ];

    protected $casts = [
        'starts_on' => 'date',
        'ends_on' => 'date',
        'is_current' => 'boolean',
    ];

    protected static function booted(): void
    {
        // Making a session current retires the school's previous current one.
        static::saved(function (AcademicSession $session): void {
            if ($session->is_current) {
                static::query()
                    ->where('school_id', $session->school_id)
                    ->whereKeyNot($session->getKey())
                    ->where('is_current', true)
                    ->update(['is_current' => false]);
            }
        });
    }

    public static function currentFor(?int $schoolId): ?self
    {
        return static::query()->where('school_id', $schoolId)->where('is_current', true)->first();
    }

    /**
     * The other semester's session of the same academic year (e.g. the
     * Second Semester session paired with this First Semester one), if the
     * year is tagged and that sibling exists.
     */
    public function siblingSemester(): ?self
    {
        if ($this->academic_year === null) {
            return null;
        }

        return static::query()
            ->where('school_id', $this->school_id)
            ->where('academic_year', $this->academic_year)
            ->where('semester', '!=', $this->semester)
            ->first();
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function courseRegistrations(): HasMany
    {
        return $this->hasMany(CourseRegistration::class);
    }
}
