<?php

namespace App\Models;

use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class CbtAttempt extends Model
{
    use HasFactory;

    protected $fillable = [
        'cbt_test_id',
        'student_id',
        'started_at',
        'submitted_at',
        'status',
        'score',
        'expires_at',
        'session_token',
        'session_claimed_at',
        'claim_count',
        'last_heartbeat_at',
        'violation_count',
        'finalized_reason',
        'started_ip',
        'started_user_agent',
        'seed',
        'attempt_number',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'submitted_at' => 'datetime',
        'score' => 'decimal:2',
        'expires_at' => 'datetime',
        'session_claimed_at' => 'datetime',
        'last_heartbeat_at' => 'datetime',
        'claim_count' => 'integer',
        'violation_count' => 'integer',
        'attempt_number' => 'integer',
    ];

    protected $hidden = ['session_token'];

    public function cbtTest(): BelongsTo
    {
        return $this->belongsTo(CbtTest::class, 'cbt_test_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * The official result this attempt produced, once it was finalized.
     */
    public function result(): HasOne
    {
        return $this->hasOne(AssessmentResult::class, 'cbt_attempt_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(CbtAttemptEvent::class)->orderBy('id');
    }

    public function isInProgress(): bool
    {
        return $this->status === 'in_progress';
    }

    /**
     * Whether the attempt's own deadline has passed, according to the server clock.
     */
    public function hasExpired(?CarbonInterface $at = null): bool
    {
        return $this->expires_at !== null && ($at ?? now())->greaterThanOrEqualTo($this->expires_at);
    }

    /**
     * Whether answers may still be synced after time ran out (the short grace
     * window that lets a student who was offline at the deadline catch up).
     */
    public function withinSyncGrace(?CarbonInterface $at = null): bool
    {
        return $this->expires_at !== null
            && ($at ?? now())->lessThanOrEqualTo($this->expires_at->copy()->addSeconds($this->cbtTest->sync_grace_seconds));
    }

    public function secondsRemaining(?CarbonInterface $at = null): int
    {
        return $this->expires_at === null ? 0 : max(0, (int) ($at ?? now())->diffInSeconds($this->expires_at, false));
    }

    public function recordEvent(string $type, bool $counted = false, array $meta = [], ?CarbonInterface $occurredAt = null, ?string $clientEventId = null): CbtAttemptEvent
    {
        return $this->events()->create([
            'type' => $type,
            'counted' => $counted,
            'occurred_at' => $occurredAt,
            'received_at' => now(),
            'meta' => $meta ?: null,
            'client_event_id' => $clientEventId,
        ]);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(CbtAnswer::class, 'cbt_attempt_id');
    }

    public function isFinalized(): bool
    {
        return in_array($this->status, ['submitted', 'auto_submitted'], true);
    }

    /**
     * Ends the attempt and grades it automatically. Every MCQ and true/false
     * answer is marked against the question's correct option; a missing answer
     * scores nothing. The raw score is the total marks earned; saving it as a
     * finalized attempt is what turns it into an official result.
     */
    public function finalize(bool $auto = false, ?string $reason = null): void
    {
        if ($this->isFinalized()) {
            return;
        }

        $questions = $this->cbtTest->questions()->with('options')->get();
        $answers = $this->answers()->get()->keyBy('cbt_question_id');
        $score = 0;

        foreach ($questions as $question) {
            $answer = $answers->get($question->id);

            if (! $answer) {
                continue;
            }

            $correct = $question->options->firstWhere('is_correct', true);
            $isCorrect = $correct !== null && $answer->cbt_option_id === $correct->id;

            $answer->update(['is_correct' => $isCorrect, 'marks_awarded' => $isCorrect ? $question->marks : 0]);
            $score += $isCorrect ? $question->marks : 0;
        }

        $this->update([
            'status' => $auto ? 'auto_submitted' : 'submitted',
            'submitted_at' => now(),
            'score' => $score,
            'finalized_reason' => $reason ?? ($auto ? 'time_expired' : 'student'),
            'session_token' => null,
        ]);

        CbtAccessCode::where('attempt_id', $this->id)->update(['status' => CbtAccessCode::USED, 'used_at' => now()]);
    }

    public function accessCode(): HasOne
    {
        return $this->hasOne(CbtAccessCode::class, 'attempt_id');
    }

    /**
     * Lets an Admin or Exam Officer give the student a fresh attempt - for a
     * technical problem, a violation auto-submit, or any other approved
     * reason; the only requirement is that this attempt already ended. The
     * previous answers are cleared and the attempt is reset in place with a
     * new deadline; the violations and score that ended it stay in the
     * attempt's own (temporary) event history, and a second, permanent
     * record of who authorized it and why is written to the CBT's own
     * (permanent) history, so it survives the attempt data being cleaned up
     * after the CBT closes. The CBT itself must still be live - reopen it
     * first if it has already closed.
     *
     * The student's access code is reset too (or issued fresh, if somehow
     * missing): a retake is a new sitting, so it needs the officer to hand
     * out a new code in the hall again before the student can resume.
     *
     * @return string the new access code's plaintext, to hand to the student
     */
    public function allowRetake(User $by, string $reason): string
    {
        if (! $this->isFinalized()) {
            throw new DomainException('Only an attempt that has already ended can be given a retake.');
        }

        if ($this->cbtTest->status !== CbtTest::LIVE) {
            throw new DomainException('The CBT must be live (reopen it first) to grant a retake.');
        }

        if (trim($reason) === '') {
            throw new DomainException('Give a reason for allowing a retake.');
        }

        $hasRegistration = CourseRegistration::query()
            ->where('student_id', $this->student_id)
            ->where('course_id', $this->cbtTest->course_id)
            ->where('academic_session_id', $this->cbtTest->academic_session_id)
            ->where('status', 'approved')
            ->exists();

        if (! $hasRegistration) {
            throw new DomainException('This student no longer has an approved registration for this course and session, so a retake cannot be granted.');
        }

        if (SemesterResult::lockedFor($this->student_id, $this->cbtTest->academic_session_id)) {
            throw new DomainException(ResultCompilation::LOCKED_MESSAGE);
        }

        $cbt = $this->cbtTest;
        $expires = now()->addMinutes($cbt->duration_minutes);

        if ($cbt->ends_at !== null && $cbt->ends_at->lessThan($expires)) {
            $expires = $cbt->ends_at->copy();
        }

        return DB::transaction(function () use ($by, $reason, $expires, $cbt): string {
            $previousScore = $this->score;
            $previousReason = $this->finalized_reason;
            $previousViolations = $this->violation_count;
            $previousAttemptNumber = $this->attempt_number;

            $this->answers()->delete();

            $this->update([
                'status' => 'in_progress',
                'started_at' => now(),
                'submitted_at' => null,
                'expires_at' => $expires,
                'score' => null,
                'finalized_reason' => null,
                'session_token' => null,
                'session_claimed_at' => null,
                'claim_count' => 0,
                'violation_count' => 0,
                'last_heartbeat_at' => null,
                'seed' => random_int(1, 2_000_000_000),
                'attempt_number' => $previousAttemptNumber + 1,
            ]);

            $accessCode = CbtAccessCode::query()
                ->where('cbt_test_id', $cbt->id)
                ->where('student_id', $this->student_id)
                ->first();

            $newCode = $accessCode !== null
                ? $accessCode->resetForRetake()
                : CbtAccessCode::issueFor($cbt, $this->student, $by, $cbt->ends_at)['plaintext'];

            $this->recordEvent('retake_granted', false, [
                'granted_by' => $by->id,
                'granted_by_name' => $by->name,
                'reason' => $reason,
                'previous_score' => $previousScore !== null ? (float) $previousScore : null,
                'previous_finalized_reason' => $previousReason,
                'previous_violations' => $previousViolations,
                'new_expires_at' => $expires->toIso8601String(),
            ]);

            // permanent (cbt_test_events survives the cleanup that deletes
            // cbt_attempt_events once the CBT closes) - the durable record of
            // who authorized this retake and why.
            $cbt->recordEvent('retake_granted', $by, null, null, $reason, [
                'student_id' => $this->student_id,
                'cbt_attempt_id' => $this->id,
                'attempt_number_before' => $previousAttemptNumber,
                'previous_score' => $previousScore !== null ? (float) $previousScore : null,
                'previous_finalized_reason' => $previousReason,
            ]);

            return $newCode;
        });
    }
}
