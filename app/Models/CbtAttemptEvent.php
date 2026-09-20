<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry in the append-only log of a CBT attempt.
 */
class CbtAttemptEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['cbt_attempt_id', 'type', 'counted', 'occurred_at', 'received_at', 'meta', 'client_event_id'];

    protected $casts = [
        'counted' => 'boolean',
        'occurred_at' => 'datetime',
        'received_at' => 'datetime',
        'meta' => 'array',
    ];

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(CbtAttempt::class, 'cbt_attempt_id');
    }

    public function label(): string
    {
        return match ($this->type) {
            'started' => 'Started the CBT',
            'resumed' => 'Resumed the attempt',
            'session_claimed' => 'Took the attempt over from another window',
            'tab_hidden' => 'Left the CBT page (tab or window hidden)',
            'page_hide' => 'Navigated away from the CBT page',
            'window_blur' => 'Clicked outside the CBT window',
            'offline' => 'Connection lost',
            'online' => 'Connection restored',
            'sync_failed' => 'Answers could not be synchronised',
            'warning_issued' => 'Warning shown to the student',
            'submitted' => 'Submitted by the student',
            'time_expired' => 'Time expired',
            'auto_submitted' => 'Automatically submitted',
            'late_answers_accepted' => 'Answers synced after time ran out',
            default => ucfirst(str_replace('_', ' ', $this->type)),
        };
    }
}
