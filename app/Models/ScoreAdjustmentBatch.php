<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A requested change to scores, decided as a whole: a correction (one mark)
 * or a moderation (marks added to or taken from course totals). Written only
 * by the score adjustment actions.
 */
class ScoreAdjustmentBatch extends Model
{
    public const CORRECTION = 'correction';

    public const MODERATION = 'moderation';

    public const KINDS = [
        self::CORRECTION => 'Correction',
        self::MODERATION => 'Moderation',
    ];

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const STATUSES = [
        self::PENDING => 'Waiting for a decision',
        self::APPROVED => 'Approved',
        self::REJECTED => 'Rejected',
    ];

    protected $fillable = [
        'school_id', 'academic_session_id', 'course_id', 'kind', 'reason', 'status', 'crosses_pass_threshold', 'self_approved',
        'self_approval_reason', 'requested_by', 'requested_at', 'decided_by', 'decided_at', 'decision_note',
    ];

    protected $casts = [
        'crosses_pass_threshold' => 'boolean',
        'self_approved' => 'boolean',
        'requested_at' => 'datetime',
        'decided_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(ScoreAdjustment::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }
}
