<?php

namespace App\Models;

use Database\Factories\CbtOptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CbtOption extends Model
{
    /** @use HasFactory<CbtOptionFactory> */
    use HasFactory;

    protected $fillable = [
        'cbt_question_id',
        'option_text',
        'is_correct',
        'order',
    ];

    protected $casts = [
        'is_correct' => 'boolean',
        'order' => 'integer',
    ];

    public function question(): BelongsTo
    {
        return $this->belongsTo(CbtQuestion::class, 'cbt_question_id');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(CbtAnswer::class, 'cbt_option_id');
    }
}
