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
            'submitted' => 'Submitted for review',
            'returned' => 'Returned to lecturer',
            'approved' => 'CBT approved',
            'live' => 'CBT opened (live)',
            'closed' => 'CBT closed',
            'finalized' => 'Results finalized',
            'reopened' => 'CBT reopened',
            default => ucfirst($this->event),
        };
    }
}
