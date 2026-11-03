<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentLevelHistory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'school_id', 'student_id', 'from_level_code', 'to_level_code', 'academic_year',
        'promotion_decision_id', 'changed_by', 'user_id', 'reason', 'changed_at',
    ];

    protected $casts = [
        'changed_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
