<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The record of one assessment merged into another of the same course and
 * semester: what the merged one was, which marks moved, and the lower marks
 * dropped for students marked in both.
 */
class AssessmentMerge extends Model
{
    protected $fillable = [
        'school_id', 'course_id', 'academic_session_id', 'assessment_id',
        'merged_title', 'merged_type', 'merged_max_score', 'merged_cbt_test_id', 'kept_max_score',
        'moved_result_ids', 'converted_count', 'dropped_marks', 'reason', 'merged_by',
    ];

    protected $casts = [
        'merged_max_score' => 'decimal:2',
        'kept_max_score' => 'decimal:2',
        'moved_result_ids' => 'array',
        'dropped_marks' => 'array',
    ];

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    public function mergedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'merged_by');
    }
}
