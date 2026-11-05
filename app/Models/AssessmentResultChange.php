<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry in a result's append-only score history.
 */
class AssessmentResultChange extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'assessment_result_id', 'old_score', 'new_score', 'source', 'changed_by',
        'assessment_import_id', 'cbt_attempt_id', 'score_adjustment_id', 'changed_at',
    ];

    protected $casts = [
        'old_score' => 'decimal:2',
        'new_score' => 'decimal:2',
        'changed_at' => 'datetime',
    ];

    public function result(): BelongsTo
    {
        return $this->belongsTo(AssessmentResult::class, 'assessment_result_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
