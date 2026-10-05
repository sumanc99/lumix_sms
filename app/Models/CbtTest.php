<?php

namespace App\Models;

use Database\Factories\CbtTestFactory;
use DomainException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CbtTest extends Model
{
    /** @use HasFactory<CbtTestFactory> */
    use HasFactory;

    public const TYPE_TEST = 'test';

    public const TYPE_EXAM = 'exam';

    public const DRAFT = 'draft';

    public const PENDING_REVIEW = 'pending_review';

    public const LIVE = 'live';

    public const CLOSED = 'closed';

    protected $fillable = [
        'course_id',
        'academic_session_id',
        'created_by',
        'title',
        'type',
        'duration_minutes',
        'max_score',
        'starts_at',
        'ends_at',
        'status',
        'validated_by',
        'validated_at',
        'review_note',
        'reopen_count',
        'reopened_at',
        'reopened_by',
        'violation_limit',
        'sync_grace_seconds',
        'shuffle_questions',
        'shuffle_options',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'duration_minutes' => 'integer',
        'max_score' => 'decimal:2',
        'validated_at' => 'datetime',
        'reopened_at' => 'datetime',
        'reopen_count' => 'integer',
        'violation_limit' => 'integer',
        'sync_grace_seconds' => 'integer',
        'shuffle_questions' => 'boolean',
        'shuffle_options' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::created(fn (CbtTest $cbt) => $cbt->recordEvent('created', $cbt->createdBy, null, $cbt->status));
    }

    public function events(): HasMany
    {
        return $this->hasMany(CbtTestEvent::class)->orderBy('id');
    }

    public function reopenedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    /**
     * Adds an entry to the CBT's history. When no user is given, the signed-in
     * staff member (if any) is recorded.
     *
     * @param  array<string, mixed>  $meta
     */
    public function recordEvent(string $event, ?User $by = null, ?string $from = null, ?string $to = null, ?string $note = null, array $meta = []): CbtTestEvent
    {
        $by ??= auth()->user() instanceof User ? auth()->user() : null;

        return $this->events()->create([
            'event' => $event,
            'from_status' => $from,
            'to_status' => $to,
            'user_id' => $by?->id,
            'note' => $note,
            'meta' => $meta ?: null,
            'created_at' => now(),
        ]);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    /**
     * The assessment created for this CBT when it went live; its results are
     * the students' marks from this CBT.
     */
    public function assessment(): HasOne
    {
        return $this->hasOne(Assessment::class);
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(CbtQuestion::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(CbtAttempt::class);
    }

    /**
     * Total of the question marks; what the students' raw scores are out of.
     */
    public function totalMarks(): int
    {
        return (int) $this->questions()->sum('marks');
    }

    /**
     * What the result counts out of: the configured maximum, or the question total.
     */
    public function resultMaxScore(): float
    {
        return (float) ($this->max_score ?? $this->totalMarks());
    }

    /**
     * A raw CBT score converted to the assessment's maximum (e.g. 32 of 40
     * marks on a CBT that counts out of 20 becomes 16).
     */
    public function scaledScore(float $raw): float
    {
        $total = $this->totalMarks();

        return $total === 0 ? 0.0 : round($raw / $total * $this->resultMaxScore(), 2);
    }

    /**
     * How many counted violations end the attempt: the CBT's own setting, or
     * the default for its type (2 for an exam, 3 for a test).
     */
    public function effectiveViolationLimit(): int
    {
        return $this->violation_limit ?? ($this->type === self::TYPE_EXAM ? 2 : 3);
    }

    /**
     * Live CBTs a student is registered for (approved registration for the
     * course in the CBT's session), inside the student's own school.
     *
     * @param  Builder<CbtTest>  $query
     */
    public function scopeAvailableTo(Builder $query, Student $student): void
    {
        $query->where('status', self::LIVE)
            ->whereHas('course', fn (Builder $courses) => $courses->where('school_id', $student->school_id))
            ->whereExists(fn ($registration) => $registration
                ->selectRaw('1')
                ->from('course_registrations')
                ->whereColumn('course_registrations.course_id', 'cbt_tests.course_id')
                ->whereColumn('course_registrations.academic_session_id', 'cbt_tests.academic_session_id')
                ->where('course_registrations.student_id', $student->id)
                ->where('course_registrations.status', 'approved'));
    }

    public function isEditable(): bool
    {
        return $this->status === self::DRAFT;
    }

    /**
     * Checks the questions are ready to be reviewed: every question is MCQ or
     * true/false with exactly one correct option (MCQ needs at least two
     * options, true/false exactly two).
     *
     * @return array<int, string> what is wrong; empty when ready
     */
    public function readinessProblems(): array
    {
        if (self::titleIsTaken($this->course_id, $this->academic_session_id, $this->title, $this->id)) {
            return [self::titleTakenMessage($this->title)];
        }

        $questions = $this->questions()->with('options')->orderBy('order')->get();

        if ($questions->isEmpty()) {
            return ['Add at least one question.'];
        }

        $problems = [];

        foreach ($questions->values() as $index => $question) {
            $number = $index + 1;
            $options = $question->options;

            if (! in_array($question->type, ['mcq', 'true_false'], true)) {
                $problems[] = "Question {$number} must be multiple choice or true/false.";
            }

            if ($options->where('is_correct', true)->count() !== 1) {
                $problems[] = "Question {$number} needs exactly one correct option.";
            }

            if ($question->type === 'true_false' && $options->count() !== 2) {
                $problems[] = "Question {$number} (true/false) needs exactly two options.";
            }

            if ($question->type === 'mcq' && $options->count() < 2) {
                $problems[] = "Question {$number} needs at least two options.";
            }

            if ($question->marks < 1) {
                $problems[] = "Question {$number} needs at least 1 mark.";
            }
        }

        return $problems;
    }

    /**
     * Whether another CBT, or an assessment (its official column in the marks
     * sheet), already uses this title for the course in the semester. Every
     * live CBT becomes an assessment, and an assessment's title is unique per
     * course and semester.
     */
    public static function titleIsTaken(int $courseId, int $sessionId, string $title, ?int $ignoreCbtId = null): bool
    {
        return self::query()
            ->where('course_id', $courseId)->where('academic_session_id', $sessionId)->where('title', $title)
            ->when($ignoreCbtId, fn ($query) => $query->whereKeyNot($ignoreCbtId))
            ->exists()
            || Assessment::query()
                ->where('course_id', $courseId)->where('academic_session_id', $sessionId)->where('title', $title)
                ->when($ignoreCbtId, fn ($query) => $query->where(fn ($inner) => $inner->whereNull('cbt_test_id')->orWhere('cbt_test_id', '!=', $ignoreCbtId)))
                ->exists();
    }

    public static function titleTakenMessage(string $title): string
    {
        return "The title \"{$title}\" is already used by another CBT or assessment of this course this semester. Give this CBT a different title (for example \"{$title} (Retake)\").";
    }

    /**
     * The lecturer hands the CBT to the Exam Officer for review.
     */
    public function submitForReview(): void
    {
        if ($this->status !== self::DRAFT) {
            throw new DomainException('Only a draft can be submitted for review.');
        }

        if ($problems = $this->readinessProblems()) {
            throw new DomainException(implode(' ', $problems));
        }

        $this->update(['status' => self::PENDING_REVIEW, 'review_note' => null]);
        $this->recordEvent('submitted', null, self::DRAFT, self::PENDING_REVIEW);
    }

    /**
     * The Admin's one-click path: skips the separate review step and takes a
     * draft straight to live, same as submitForReview() immediately followed
     * by approve() - both steps are still recorded in the CBT's history.
     */
    public function submitAndApprove(User $reviewer): Assessment
    {
        $this->submitForReview();

        return $this->approve($reviewer);
    }

    /**
     * Runs a change that makes this CBT live while holding a lock on this one
     * CBT, so two people acting on the very same record at once (two Exam
     * Officers approving it, or an approval racing a reopen) cannot both
     * succeed. Any number of different CBTs may be live in a school at once -
     * departments run their exams independently.
     */
    protected function whileGoingLive(callable $change): mixed
    {
        try {
            return Cache::lock('cbt-go-live:'.$this->id, 10)->block(5, $change);
        } catch (LockTimeoutException) {
            throw new DomainException('Another approval is being processed right now. Please try again in a moment.');
        }
    }

    /**
     * The Exam Officer approves it: it goes live and its assessment is created,
     * so every completed attempt becomes an official result automatically.
     */
    public function approve(User $reviewer): Assessment
    {
        if ($this->status !== self::PENDING_REVIEW) {
            throw new DomainException('Only a CBT waiting for review can be approved.');
        }

        if ($problems = $this->readinessProblems()) {
            throw new DomainException(implode(' ', $problems));
        }

        return $this->whileGoingLive(fn (): Assessment => DB::transaction(function () use ($reviewer): Assessment {
            $this->update([
                'status' => self::LIVE,
                'validated_by' => $reviewer->id,
                'validated_at' => now(),
                'review_note' => null,
            ]);

            $assessment = Assessment::create([
                'course_id' => $this->course_id,
                'academic_session_id' => $this->academic_session_id,
                'title' => $this->title,
                'max_score' => $this->resultMaxScore(),
                'cbt_test_id' => $this->id,
                'created_by' => $this->created_by,
            ]);

            $this->recordEvent('approved', $reviewer, self::PENDING_REVIEW, self::LIVE, null, ['assessment_id' => $assessment->id, 'max_score' => (float) $assessment->max_score]);
            $this->recordEvent('live', $reviewer, self::PENDING_REVIEW, self::LIVE);

            return $assessment;
        }));
    }

    /**
     * The Exam Officer sends it back to the lecturer with a note.
     */
    public function returnToLecturer(User $reviewer, string $note): void
    {
        if ($this->status !== self::PENDING_REVIEW) {
            throw new DomainException('Only a CBT waiting for review can be returned.');
        }

        $this->update(['status' => self::DRAFT, 'review_note' => $note, 'validated_by' => $reviewer->id, 'validated_at' => now()]);
        $this->recordEvent('returned', $reviewer, self::PENDING_REVIEW, self::DRAFT, $note);
    }

    /**
     * Ends the CBT: attempts still in progress are submitted and graded, then
     * the assessment is finalized, making its results official.
     */
    public function close(?User $by = null): void
    {
        if ($this->status !== self::LIVE) {
            throw new DomainException('Only a live CBT can be closed.');
        }

        DB::transaction(function () use ($by): void {
            $inProgress = $this->attempts()->where('status', 'in_progress')->get();
            $inProgress->each->finalize(auto: true, reason: 'cbt_closed');

            $this->update(['status' => self::CLOSED]);
            $this->recordEvent('closed', $by, self::LIVE, self::CLOSED, null, ['attempts_auto_submitted' => $inProgress->count()]);

            if ($assessment = $this->assessment) {
                $assessment->update(['status' => Assessment::STATUS_FINALIZED, 'finalized_at' => now()]);
                $this->recordEvent('finalized', $by, self::CLOSED, self::CLOSED, null, ['results' => $assessment->results()->count()]);
            }
        });
    }

    /**
     * The Exam Officer reopens a closed CBT for students who have not taken it
     * yet. It has no closing time any more, so it stays open until it is closed
     * again (the old closing time is kept in the history). Nothing is deleted or overwritten: every
     * existing attempt and official result stays exactly as it is, and a
     * student who already has an attempt cannot take it again (one attempt per
     * student). The assessment is only unlocked so the new attempts can be
     * recorded, and it is finalized again when the CBT is closed. A CBT of a
     * past semester cannot be reopened.
     */
    public function reopen(User $officer, string $reason): void
    {
        if ($this->status !== self::CLOSED) {
            throw new DomainException('Only a closed CBT can be reopened.');
        }

        if (! $this->academicSession->is_current) {
            throw new DomainException('This CBT belongs to a past semester, so it cannot be reopened.');
        }

        if (trim($reason) === '') {
            throw new DomainException('Give a reason for reopening this CBT.');
        }

        $this->whileGoingLive(fn () => DB::transaction(function () use ($officer, $reason): void {
            $previousEnd = $this->ends_at;
            $attempts = $this->attempts()->count();
            $results = $this->assessment?->results()->count() ?? 0;

            $this->update([
                'status' => self::LIVE,
                'ends_at' => null,
                'reopen_count' => $this->reopen_count + 1,
                'reopened_at' => now(),
                'reopened_by' => $officer->id,
            ]);

            $this->assessment?->update(['status' => Assessment::STATUS_OPEN, 'finalized_at' => null]);

            $this->recordEvent('reopened', $officer, self::CLOSED, self::LIVE, $reason, [
                'round' => $this->reopen_count,
                'previous_ends_at' => $previousEnd?->toIso8601String(),
                'new_ends_at' => null,
                'attempts_kept' => $attempts,
                'results_kept' => $results,
            ]);
        }));
    }

    /**
     * Lets an Admin change a CBT's opening/closing time once it has left
     * draft - the normal edit form is locked by then. Most useful right
     * after a reopen, which clears the closing time entirely.
     */
    public function reschedule(User $by, ?string $startsAt, ?string $endsAt): void
    {
        if ($this->status === self::DRAFT) {
            throw new DomainException('Edit the CBT directly while it is still a draft.');
        }

        $previousStarts = $this->starts_at;
        $previousEnds = $this->ends_at;

        $this->update(['starts_at' => $startsAt, 'ends_at' => $endsAt]);

        $this->recordEvent('rescheduled', $by, $this->status, $this->status, null, [
            'previous_starts_at' => $previousStarts?->toIso8601String(),
            'previous_ends_at' => $previousEnds?->toIso8601String(),
            'new_starts_at' => $this->starts_at?->toIso8601String(),
            'new_ends_at' => $this->ends_at?->toIso8601String(),
        ]);
    }

    /**
     * Whether a student may start this CBT: it is live, inside its window, the
     * student has an approved registration for the course in its session, and
     * has not already submitted an attempt (one attempt per student, also after
     * a reopen).
     */
    public function canBeTakenBy(Student $student): bool
    {
        return $this->status === self::LIVE
            && ($this->starts_at === null || $this->starts_at->isPast())
            && ($this->ends_at === null || $this->ends_at->isFuture())
            && ! $this->attempts()->where('student_id', $student->id)->whereIn('status', ['submitted', 'auto_submitted'])->exists()
            && CourseRegistration::query()
                ->where('student_id', $student->id)
                ->where('course_id', $this->course_id)
                ->where('academic_session_id', $this->academic_session_id)
                ->where('status', 'approved')
                ->exists();
    }
}
