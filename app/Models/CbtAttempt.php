<?php

namespace App\Models;

use App\Observers\CbtAttemptObserver;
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
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'submitted_at' => 'datetime',
        'score' => 'decimal:2',
    ];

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
    public function finalize(bool $auto = false): void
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
        ]);
    }
}
