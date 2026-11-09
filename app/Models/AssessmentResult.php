<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * A student's mark for one assessment. It belongs to the student's approved
 * registration for the course and session, so a mark cannot exist for a
 * student who is not registered. The source (manual or CBT) is the
 * assessment's; cbt_attempt_id or assessment_import_id trace it back.
 */
class AssessmentResult extends Model
{
    use HasFactory;

    public const RECORDED = 'recorded';

    public const ABSENT = 'absent';

    public const FINALIZED_MESSAGE = 'This assessment has been finalized, so its marks can no longer be changed. Nothing was saved.';

    protected $fillable = [
        'assessment_id', 'course_registration_id', 'student_id', 'course_id', 'academic_session_id',
        'score', 'status', 'recorded_by', 'cbt_attempt_id', 'assessment_import_id', 'recorded_at',
    ];

    protected $casts = [
        'score' => 'decimal:2',
        'recorded_at' => 'datetime',
    ];

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(CourseRegistration::class, 'course_registration_id');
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

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function cbtAttempt(): BelongsTo
    {
        return $this->belongsTo(CbtAttempt::class);
    }

    public function assessmentImport(): BelongsTo
    {
        return $this->belongsTo(AssessmentImport::class);
    }

    public function changes(): HasMany
    {
        return $this->hasMany(AssessmentResultChange::class);
    }

    /**
     * Records (or updates) one student's mark and appends the change to its
     * history when the score differs. Refused once the assessment is finalized, or
     * for a score outside 0 to the assessment's maximum. Safe to call repeatedly with the same
     * data: nothing is duplicated and nothing is logged.
     */
    public static function record(
        Assessment $assessment,
        CourseRegistration $registration,
        ?float $score,
        ?User $by = null,
        ?AssessmentImport $import = null,
        ?CbtAttempt $attempt = null,
    ): self {
        if ($registration->status !== 'approved'
            || $registration->course_id !== $assessment->course_id
            || $registration->academic_session_id !== $assessment->academic_session_id) {
            throw new DomainException('A mark can only be recorded for a student with an approved registration for this course and session.');
        }

        static::ensureWithinMaximum($assessment, $score);

        return DB::transaction(function () use ($assessment, $registration, $score, $by, $import, $attempt): self {
            static::ensureAssessmentOpen($assessment);

            if ($registration->hasLockedResult()) {
                throw new DomainException(ResultCompilation::LOCKED_MESSAGE);
            }

            $result = static::query()
                ->where('assessment_id', $assessment->id)
                ->where('student_id', $registration->student_id)
                ->first() ?? new static;

            $old = $result->exists ? $result->score : null;
            $unchanged = $result->exists && $old !== null && $score !== null && (float) $old === $score;

            if ($unchanged && ($attempt === null || $result->cbt_attempt_id === $attempt->id)) {
                return $result;
            }

            $result->fill([
                'assessment_id' => $assessment->id,
                'course_registration_id' => $registration->id,
                'student_id' => $registration->student_id,
                'course_id' => $assessment->course_id,
                'academic_session_id' => $assessment->academic_session_id,
                'score' => $score,
                'status' => $score === null ? self::ABSENT : self::RECORDED,
                'recorded_by' => $by?->id,
                'cbt_attempt_id' => $attempt?->id,
                'assessment_import_id' => $import?->id,
                'recorded_at' => now(),
            ])->save();

            if ($old === null || $score === null || (float) $old !== $score) {
                $result->changes()->create([
                    'old_score' => $old,
                    'new_score' => $score,
                    'source' => $assessment->source,
                    'changed_by' => $by?->id,
                    'assessment_import_id' => $import?->id,
                    'cbt_attempt_id' => $attempt?->id,
                    'changed_at' => now(),
                ]);
            }

            return $result;
        });
    }

    /**
     * Records many students' marks for one assessment in a fixed handful of
     * queries (used by mark uploads). Same rules as record(): refused once the
     * assessment is finalized or for any score outside 0 to its maximum, only approved
     * registrations for the assessment's course and session, unchanged scores
     * are skipped, and every real change is added to the history.
     *
     * @param  array<int, array{registration: CourseRegistration, score: float}>  $entries
     * @return int how many marks were created or changed
     */
    public static function recordMany(Assessment $assessment, array $entries, ?User $by = null, ?AssessmentImport $import = null): int
    {
        $entries = collect($entries)->keyBy(fn (array $entry): int => $entry['registration']->student_id);

        foreach ($entries as $entry) {
            $registration = $entry['registration'];

            if ($registration->status !== 'approved'
                || $registration->course_id !== $assessment->course_id
                || $registration->academic_session_id !== $assessment->academic_session_id) {
                throw new DomainException('A mark can only be recorded for a student with an approved registration for this course and session.');
            }

            static::ensureWithinMaximum($assessment, $entry['score']);
        }

        return DB::transaction(function () use ($assessment, $entries, $by, $import): int {
            static::ensureAssessmentOpen($assessment);

            $locked = CourseResult::query()
                ->whereIn('course_registration_id', $entries->map(fn (array $entry): int => $entry['registration']->id)->values())
                ->whereHas('semesterResult.compilation', fn ($query) => $query->locking())
                ->exists();

            if ($locked) {
                throw new DomainException(ResultCompilation::LOCKED_MESSAGE);
            }

            $existing = static::query()
                ->where('assessment_id', $assessment->id)
                ->whereIn('student_id', $entries->keys())
                ->get()
                ->keyBy('student_id');

            $now = now();
            $rows = [];
            $old = [];

            foreach ($entries as $studentId => $entry) {
                $before = $existing->get($studentId)?->score;

                if ($before !== null && (float) $before === $entry['score']) {
                    continue;
                }

                $old[$studentId] = $before;
                $rows[] = [
                    'assessment_id' => $assessment->id,
                    'course_registration_id' => $entry['registration']->id,
                    'student_id' => $studentId,
                    'course_id' => $assessment->course_id,
                    'academic_session_id' => $assessment->academic_session_id,
                    'score' => $entry['score'],
                    'status' => self::RECORDED,
                    'recorded_by' => $by?->id,
                    'cbt_attempt_id' => null,
                    'assessment_import_id' => $import?->id,
                    'recorded_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($rows === []) {
                return 0;
            }

            static::upsert($rows, ['assessment_id', 'student_id'], [
                'course_registration_id', 'score', 'status', 'recorded_by', 'cbt_attempt_id', 'assessment_import_id', 'recorded_at', 'updated_at',
            ]);

            $ids = static::query()->where('assessment_id', $assessment->id)->whereIn('student_id', array_keys($old))->pluck('id', 'student_id');

            AssessmentResultChange::insert(collect($rows)->map(fn (array $row): array => [
                'assessment_result_id' => $ids[$row['student_id']],
                'old_score' => $old[$row['student_id']],
                'new_score' => $row['score'],
                'source' => $assessment->source,
                'changed_by' => $by?->id,
                'assessment_import_id' => $import?->id,
                'cbt_attempt_id' => null,
                'changed_at' => $now,
            ])->all());

            return count($rows);
        });
    }

    /**
     * Writes the mark an approved correction sets, and adds it to the mark's
     * history (source "correction", linked to the adjustment). The one way a
     * mark changes on a finalized assessment or under compiled results: the
     * correction was requested with a reason and approved, and its batch of
     * results is marked out of date by the caller.
     */
    public static function applyCorrection(ScoreAdjustment $adjustment, User $by): self
    {
        $registration = $adjustment->registration;
        $assessment = $adjustment->assessment;
        static::ensureWithinMaximum($assessment, (float) $adjustment->new_score);

        $result = static::query()
            ->where('assessment_id', $assessment->id)
            ->where('student_id', $registration->student_id)
            ->first() ?? new static;

        $old = $result->exists ? $result->score : null;

        $result->fill([
            'assessment_id' => $assessment->id,
            'course_registration_id' => $registration->id,
            'student_id' => $registration->student_id,
            'course_id' => $assessment->course_id,
            'academic_session_id' => $assessment->academic_session_id,
            'score' => $adjustment->new_score,
            'status' => self::RECORDED,
            'recorded_by' => $by->id,
            'recorded_at' => now(),
        ])->save();

        $result->changes()->create([
            'old_score' => $old,
            'new_score' => $adjustment->new_score,
            'source' => 'correction',
            'changed_by' => $by->id,
            'score_adjustment_id' => $adjustment->id,
            'changed_at' => now(),
        ]);

        return $result;
    }

    /**
     * Reads the assessment's status from the database, not the object passed
     * in (it may be stale), and locks the row, so it can't be finalized while
     * these marks are being written.
     *
     * @throws DomainException when the assessment is finalized
     */
    /**
     * Every way a mark is saved comes through here, so a mark can never be
     * outside 0 to the assessment's maximum, whichever screen or script
     * records it. Null (absent) is always allowed.
     *
     * @throws DomainException saying the allowed range
     */
    protected static function ensureWithinMaximum(Assessment $assessment, ?float $score): void
    {
        if ($score !== null && ($score < 0 || $score > (float) $assessment->max_score)) {
            throw new DomainException("A mark for \"{$assessment->title}\" must be between 0 and ".number_format((float) $assessment->max_score, 2).' (got '.number_format($score, 2).'). Nothing was saved.');
        }
    }

    protected static function ensureAssessmentOpen(Assessment $assessment): void
    {
        $status = Assessment::query()->whereKey($assessment->id)->lockForUpdate()->value('status');

        if ($status === Assessment::STATUS_FINALIZED) {
            throw new DomainException(self::FINALIZED_MESSAGE);
        }
    }
}
