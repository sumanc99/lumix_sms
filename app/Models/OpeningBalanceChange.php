<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change to a student's opening balance, with who made it and why.
 */
class OpeningBalanceChange extends Model
{
    public const ACTIONS = [
        'imported' => 'Imported',
        'replaced' => 'Replaced by an import',
        'edited' => 'Edited',
        'linked' => 'Course linked',
        'reviewed' => 'CGPA difference reviewed',
        'deleted' => 'Deleted',
    ];

    public $timestamps = false;

    protected $fillable = [
        'school_id', 'student_id', 'opening_balance_id', 'opening_balance_import_id', 'action',
        'old_values', 'new_values', 'reason', 'changed_by', 'user_id', 'changed_at',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'changed_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
