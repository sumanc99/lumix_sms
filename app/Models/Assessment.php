<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One thing that is marked for a course in a session (semester): a CA test or
 * an exam, recorded either manually (uploaded marks) or by a CBT. Its
 * `type` (test | exam) and `source` (manual | cbt) are what the Result
 * Compiler uses to tell CA, exam and CBT marks apart. Semester comes from the
 * session and level from the course.
 */
class Assessment extends Model
{
    use HasFactory;

    public const TYPE_TEST = 'test';

    public const TYPE_EXAM = 'exam';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_CBT = 'cbt';

    public const STATUS_OPEN = 'open';

    public const STATUS_FINALIZED = 'finalized';

    protected $fillable = [
        'school_id', 'course_id', 'academic_session_id', 'title', 'type', 'source',
        'max_score', 'status', 'cbt_test_id', 'created_by', 'finalized_at',
    ];

    protected $casts = [
        'max_score' => 'decimal:2',
        'finalized_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (Assessment $assessment): void {
            $assessment->school_id ??= Course::query()->whereKey($assessment->course_id)->value('school_id');

            // a CBT assessment always mirrors its CBT; anything else is manually recorded
            if ($assessment->cbt_test_id !== null) {
                $assessment->source = self::SOURCE_CBT;
                $assessment->type = CbtTest::query()->whereKey($assessment->cbt_test_id)->value('type');
            } else {
                $assessment->source = self::SOURCE_MANUAL;
            }
        });

        static::deleting(function (Assessment $assessment): void {
            if ($assessment->hasLockedResults()) {
                throw new DomainException(ResultCompilation::LOCKED_MESSAGE);
            }
        });

        // marks results were compiled from stay final (a CBT reopen goes through here too)
        static::updating(function (Assessment $assessment): void {
            if ($assessment->getOriginal('status') === self::STATUS_FINALIZED && $assessment->status !== self::STATUS_FINALIZED && $assessment->hasLockedResults()) {
                throw new DomainException(ResultCompilation::LOCKED_MESSAGE);
            }
        });
    }

    /**
     * Results were compiled (and not reopened) for students of this course in
     * this session, so the assessment can't be reopened.
     */
    public function hasLockedResults(): bool
    {
        return CourseResult::query()
            ->where('course_id', $this->course_id)
            ->whereHas('semesterResult', fn ($query) => $query
                ->where('academic_session_id', $this->academic_session_id)
                ->whereHas('compilation', fn ($compilation) => $compilation->locking()))
            ->exists();
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function cbtTest(): BelongsTo
    {
        return $this->belongsTo(CbtTest::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function results(): HasMany
    {
        return $this->hasMany(AssessmentResult::class);
    }

    /**
     * @param  Builder<Assessment>  $query
     */
    public function scopeTests(Builder $query): void
    {
        $query->where('type', self::TYPE_TEST);
    }

    /**
     * @param  Builder<Assessment>  $query
     */
    public function scopeExams(Builder $query): void
    {
        $query->where('type', self::TYPE_EXAM);
    }

    /**
     * @param  Builder<Assessment>  $query
     */
    public function scopeManuallyRecorded(Builder $query): void
    {
        $query->where('source', self::SOURCE_MANUAL);
    }

    /**
     * @param  Builder<Assessment>  $query
     */
    public function scopeFromCbt(Builder $query): void
    {
        $query->where('source', self::SOURCE_CBT);
    }

    public function isFinalized(): bool
    {
        return $this->status === self::STATUS_FINALIZED;
    }

    public function isCbt(): bool
    {
        return $this->source === self::SOURCE_CBT;
    }
}
