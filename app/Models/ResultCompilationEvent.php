<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One step taken on a batch of results, by whom and when.
 */
class ResultCompilationEvent extends Model
{
    public const EVENTS = [
        'compiled' => 'Compiled',
        'recompiled' => 'Compiled again',
        'submitted' => 'Submitted',
        'approved' => 'Approved',
        'finalized' => 'Finalized',
        'discarded' => 'Discarded',
        'reopened' => 'Reopened',
        'marked_stale' => 'Marked out of date',
    ];

    public $timestamps = false;

    protected $fillable = ['result_compilation_id', 'event', 'by', 'user_id', 'note', 'data', 'happened_at'];

    protected $casts = [
        'data' => 'array',
        'happened_at' => 'datetime',
    ];

    public function compilation(): BelongsTo
    {
        return $this->belongsTo(ResultCompilation::class, 'result_compilation_id');
    }
}
