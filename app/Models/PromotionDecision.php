<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's promotion for one academic year: what the rules recommend and
 * why, what was decided (the recommendation, or an override with a reason),
 * and whether it was applied. Written only by EvaluatePromotions and
 * ManagePromotionDecisions.
 */
class PromotionDecision extends Model
{
    public const RECOMMENDED = 'recommended';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const APPLIED = 'applied';

    public const SUPERSEDED = 'superseded';

    public const STATUSES = [
        self::RECOMMENDED => 'Recommended',
        self::APPROVED => 'Approved',
        self::REJECTED => 'Rejected',
        self::APPLIED => 'Applied',
        self::SUPERSEDED => 'Superseded',
    ];

    /**
     * What happens to the student, by movement.
     */
    public const MOVEMENTS = [
        'next' => 'Moves to the next level',
        'stay' => 'Stays on the same level',
        'none' => 'Leaves',
        'graduate' => 'Graduates',
        'final_stay' => 'Stays on the final level: not promoted',
    ];

    protected $fillable = [
        'school_id', 'student_id', 'academic_year', 'department_id', 'level_code', 'is_final_level', 'result_policy_version_id',
        'is_current', 'status', 'recommended_outcome', 'recommended_movement', 'recommended_status', 'rule_number', 'criteria_report',
        'facts', 'outcomes', 'warnings', 'final_outcome', 'final_movement', 'final_status', 'override_reason', 'decision_note',
        'evaluated_by', 'evaluated_at', 'decided_by', 'decided_at', 'applied_by', 'applied_at', 'supersedes_id', 'superseded_at',
    ];

    protected $casts = [
        'is_final_level' => 'boolean',
        'is_current' => 'boolean',
        'rule_number' => 'integer',
        'criteria_report' => 'array',
        'facts' => 'array',
        'outcomes' => 'array',
        'warnings' => 'array',
        'evaluated_at' => 'datetime',
        'decided_at' => 'datetime',
        'applied_at' => 'datetime',
        'superseded_at' => 'datetime',
    ];

    /**
     * The decision in force for each student and year, not superseded ones.
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->where('is_current', true);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function policyVersion(): BelongsTo
    {
        return $this->belongsTo(ResultPolicyVersion::class, 'result_policy_version_id');
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function applier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by');
    }

    /**
     * Its status, or "superseded" once a newer decision replaced it (the
     * status it had then is kept).
     */
    public function displayStatus(): string
    {
        return $this->is_current ? $this->status : self::SUPERSEDED;
    }

    /**
     * The outcome that will be applied: the override if there is one,
     * otherwise the recommendation.
     */
    public function outcome(): string
    {
        return $this->final_outcome ?? $this->recommended_outcome;
    }

    public function movement(): string
    {
        return $this->final_movement ?? $this->recommended_movement;
    }

    public function academicStatus(): ?string
    {
        return $this->final_outcome === null ? $this->recommended_status : $this->final_status;
    }

    public function isOverridden(): bool
    {
        return $this->final_outcome !== null && $this->final_outcome !== $this->recommended_outcome;
    }

    /**
     * Whether a decision this one replaced had already been applied: the
     * student was already moved for this year, so this one can't be applied
     * again (change the level by hand if needed).
     */
    public function replacesAnAppliedDecision(): bool
    {
        $previous = $this->supersedes;

        while ($previous !== null) {
            if ($previous->applied_at !== null) {
                return true;
            }

            $previous = $previous->supersedes;
        }

        return false;
    }
}
