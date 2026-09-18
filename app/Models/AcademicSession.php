<?php

namespace App\Models;

use Database\Factories\AcademicSessionFactory;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class AcademicSession extends Model
{
    /** @use HasFactory<AcademicSessionFactory> */
    use HasFactory;

    protected $fillable = [
        'school_id',
        'name',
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
     * Copies another session's lecturer assignments into this one (same
     * school only), skipping any already present. Returns how many were added.
     */
    public function copyLecturersFrom(AcademicSession $from): int
    {
        if ($from->school_id !== $this->school_id || $from->is($this)) {
            throw new DomainException('Choose a different session from the same school.');
        }

        $now = now();

        $rows = DB::table('course_user')
            ->where('academic_session_id', $from->id)
            ->get(['course_id', 'user_id'])
            ->map(fn (object $row): array => [
                'course_id' => $row->course_id,
                'user_id' => $row->user_id,
                'academic_session_id' => $this->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

        return $rows->isEmpty() ? 0 : DB::table('course_user')->insertOrIgnore($rows->all());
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
