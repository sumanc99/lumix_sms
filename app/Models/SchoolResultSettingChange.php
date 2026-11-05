<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change to a school's results workflow settings: which, from what, to
 * what, and who.
 */
class SchoolResultSettingChange extends Model
{
    public $timestamps = false;

    protected $fillable = ['school_id', 'setting', 'old_value', 'new_value', 'changed_by', 'user_id', 'changed_at'];

    protected $casts = [
        'old_value' => 'json',
        'new_value' => 'json',
        'changed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
