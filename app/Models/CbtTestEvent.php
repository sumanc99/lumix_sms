<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry in a CBT's append-only lifecycle history.
 */
class CbtTestEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['cbt_test_id', 'event', 'from_status', 'to_status', 'user_id', 'note', 'meta', 'created_at'];

    protected $casts = [
        'meta' => 'array',
        'created_at' => 'datetime',
    ];

    public function cbtTest(): BelongsTo
    {
        return $this->belongsTo(CbtTest::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * A readable name for the event.
     */
    public function label(): string
    {
        return match ($this->event) {
            'created' => 'CBT created',
            'published' => 'CBT published',
            'closed' => 'CBT closed',
            'finalized' => 'Results finalized',
            'reopened' => 'CBT reopened',
            'retake_granted' => 'Retake authorized',
            'pin_regenerated' => 'PIN regenerated',
            'report_generated' => 'Exam report generated',
            'report_generation_failed' => 'Exam report generation failed',
            'data_purged' => 'Temporary exam data deleted',
            'cleanup_failed' => 'Cleanup of temporary exam data failed',
            default => ucfirst($this->event),
        };
    }
}
