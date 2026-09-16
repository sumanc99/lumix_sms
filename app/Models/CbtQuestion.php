<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CbtQuestion extends Model
{
    /** @use HasFactory<\Database\Factories\CbtQuestionFactory> */
    use HasFactory;

    protected $fillable = [
        'cbt_test_id',
        'question_text',
        'type',
        'marks',
        'order',
    ];

    protected $casts = [
        'marks' => 'integer',
        'order' => 'integer',
    ];

    public function cbtTest(): BelongsTo
    {
        return $this->belongsTo(CbtTest::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(CbtOption::class);
    }
}