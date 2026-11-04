<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A CGPA range that earns a label: a final class ("First Class") or a
 * standing during studies.
 */
class ClassificationBand extends Model
{
    public const KINDS = [
        'final' => 'final class',
        'standing' => 'standing',
    ];

    protected $fillable = ['school_id', 'grading_scheme_id', 'kind', 'position', 'label', 'min_cgpa', 'max_cgpa'];

    protected $casts = [
        'position' => 'integer',
    ];

    public function gradingScheme(): BelongsTo
    {
        return $this->belongsTo(GradingScheme::class);
    }
}
