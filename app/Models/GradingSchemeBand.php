<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One score band of a grading scheme, e.g. "A": 70-100 = 5 points, a pass.
 */
class GradingSchemeBand extends Model
{
    protected $fillable = ['school_id', 'grading_scheme_id', 'position', 'label', 'min_score', 'max_score', 'grade_point', 'is_pass', 'remark'];

    protected $casts = [
        'position' => 'integer',
        'is_pass' => 'boolean',
    ];

    public function gradingScheme(): BelongsTo
    {
        return $this->belongsTo(GradingScheme::class);
    }
}
