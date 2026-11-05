<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One student's part of a score adjustment: the course total and grade
 * before and after, and whether it turns a fail into a pass.
 */
class ScoreAdjustment extends Model
{
    protected $fillable = [
        'school_id', 'score_adjustment_batch_id', 'course_registration_id', 'student_id', 'assessment_id', 'original_score',
        'new_score', 'delta', 'original_total', 'new_total', 'original_grade', 'new_grade', 'crosses_pass_threshold',
    ];

    protected $casts = [
        'crosses_pass_threshold' => 'boolean',
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ScoreAdjustmentBatch::class, 'score_adjustment_batch_id');
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(CourseRegistration::class, 'course_registration_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }
}
