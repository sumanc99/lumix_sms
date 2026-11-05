<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A later semester's cumulative figures, worked out again because something
 * earlier changed; old and new side by side.
 */
class CumulativeRestatement extends Model
{
    public const CAUSES = [
        'recompiled' => 'Earlier semester compiled again',
        'opening_balance' => 'Opening balance changed',
        'equivalence' => 'Course equivalence changed',
    ];

    public $timestamps = false;

    protected $fillable = [
        'school_id', 'semester_result_id', 'cause', 'result_compilation_id', 'note',
        'old_ctcr', 'old_ctce', 'old_ctgp', 'old_cgpa', 'new_ctcr', 'new_ctce', 'new_ctgp', 'new_cgpa',
        'by', 'user_id', 'restated_at',
    ];

    protected $casts = [
        'restated_at' => 'datetime',
    ];

    public function semesterResult(): BelongsTo
    {
        return $this->belongsTo(SemesterResult::class);
    }
}
