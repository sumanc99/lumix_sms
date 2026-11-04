<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgressionPathLevel extends Model
{
    protected $fillable = ['school_id', 'progression_path_id', 'level_code', 'position', 'is_final'];

    protected $casts = [
        'position' => 'integer',
        'is_final' => 'boolean',
    ];

    public function path(): BelongsTo
    {
        return $this->belongsTo(ProgressionPath::class, 'progression_path_id');
    }
}
