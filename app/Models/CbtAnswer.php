<?php

namespace App\Models;

use Database\Factories\CbtAnswerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CbtAnswer extends Model
{
    /** @use HasFactory<CbtAnswerFactory> */
    use HasFactory;

    protected $fillable = [
        'cbt_attempt_id',
        'cbt_question_id',
        'cbt_option_id',
        'answer_text',
        'is_correct',
        'marks_awarded',
        'revision',
        'answered_at',
        'flagged',
    ];

    protected $casts = [
        'is_correct' => 'boolean',
        'marks_awarded' => 'decimal:2',
        'revision' => 'integer',
        'answered_at' => 'datetime',
        'flagged' => 'boolean',
    ];

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(CbtAttempt::class, 'cbt_attempt_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(CbtQuestion::class, 'cbt_question_id');
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(CbtOption::class, 'cbt_option_id');
    }
}
