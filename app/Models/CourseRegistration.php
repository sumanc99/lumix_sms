<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CourseRegistration extends Model
{
    use HasFactory;

    public const HAS_MARKS_MESSAGE = 'Marks have already been recorded for this course, so it can no longer be removed from the student\'s list. Removing it would delete those marks.';

    protected $fillable = [
        'student_id',
        'course_id',
        'academic_session_id',
        'is_carryover',
        'student_level_code',
        'course_level_code',
        'source',
        'status',
        'approved_by',
        'approved_at',
    ];

    protected $casts = [
        'is_carryover' => 'boolean',
        'approved_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Marks cascade away with their registration, so a registration that
        // has any is never deleted - whichever screen or method asks.
        static::deleting(function (CourseRegistration $registration): void {
            if ($registration->hasRecordedMarks()) {
                throw new DomainException(self::HAS_MARKS_MESSAGE);
            }
        });
    }

    /**
     * Whether any mark - a score or an absence - has been recorded against
     * this registration.
     */
    /**
     * A compiled result (not reopened) was worked out from this registration,
     * so its marks can't change.
     */
    public function hasLockedResult(): bool
    {
        return CourseResult::query()
            ->where('course_registration_id', $this->id)
            ->whereHas('semesterResult.compilation', fn ($query) => $query->locking())
            ->exists();
    }

    public function hasRecordedMarks(): bool
    {
        return $this->assessmentResults()->exists();
    }

    public function assessmentResults(): HasMany
    {
        return $this->hasMany(AssessmentResult::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
