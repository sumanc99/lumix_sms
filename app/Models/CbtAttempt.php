<?php

namespace App\Models;

use App\Observers\CbtAttemptObserver;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[ObservedBy(CbtAttemptObserver::class)]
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
    }
}
