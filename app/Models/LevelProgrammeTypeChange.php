<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LevelProgrammeTypeChange extends Model
{
    public const SOURCE_CONSOLE = 'console';

    public const SOURCE_ADMIN = 'admin';

    public $timestamps = false;

    protected $fillable = [
        'school_id', 'level_id', 'level_code', 'old_programme_type', 'new_programme_type',
        'source', 'changed_by', 'user_id', 'changed_at',
    ];

    protected $casts = [
        'changed_at' => 'datetime',
    ];

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
