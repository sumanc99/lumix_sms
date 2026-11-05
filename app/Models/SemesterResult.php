<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A student's results for one session: the semester's own totals and GPA,
 * and the cumulative totals and CGPA up to and including it.
 */
class SemesterResult extends Model
{
    protected $fillable = [
        'school_id', 'result_compilation_id', 'student_id', 'academic_session_id', 'semester_order', 'level_code',
        'tcr', 'tce', 'tcf', 'tgp', 'gpa', 'ctcr', 'ctce', 'ctgp', 'cgpa', 'standing', 'is_incomplete',
    ];

    protected $casts = [
        'semester_order' => 'integer',
        'tcr' => 'integer',
        'tce' => 'integer',
        'tcf' => 'integer',
        'ctcr' => 'integer',
        'ctce' => 'integer',
        'is_incomplete' => 'boolean',
    ];

    /**
     * The student's results for the session are compiled (and not reopened),
     * so their course list can't change.
     */
    public static function lockedFor(int $studentId, int $sessionId): bool
    {
        return static::query()
            ->where('student_id', $studentId)
            ->where('academic_session_id', $sessionId)
            ->whereHas('compilation', fn ($query) => $query->locking())
            ->exists();
    }

    public function compilation(): BelongsTo
    {
        return $this->belongsTo(ResultCompilation::class, 'result_compilation_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    /**
     * Newest first.
     */
    public function restatements(): HasMany
    {
        return $this->hasMany(CumulativeRestatement::class)->latest('restated_at')->latest('id');
    }

    public function courseResults(): HasMany
    {
        return $this->hasMany(CourseResult::class)->orderBy('course_code');
    }
}
