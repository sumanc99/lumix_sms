<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One session's compiled results for one department and level. Written only
 * by the result actions (CompileResultBatch, and the lifecycle steps).
 */
class ResultCompilation extends Model
{
    public const COMPILED = 'compiled';

    public const SUBMITTED = 'submitted';

    public const APPROVED = 'approved';

    public const FINALIZED = 'finalized';

    public const REOPENED = 'reopened';

    public const STATUSES = [
        self::COMPILED => 'Compiled',
        self::SUBMITTED => 'Submitted',
        self::APPROVED => 'Approved',
        self::FINALIZED => 'Finalized',
        self::REOPENED => 'Reopened',
    ];

    protected $fillable = [
        'school_id', 'academic_session_id', 'department_id', 'level_code', 'semester_order', 'result_policy_version_id',
        'policy_snapshot', 'policy_hash', 'status', 'is_stale', 'compiled_by', 'compiled_at', 'submitted_by', 'submitted_at',
        'approved_by', 'approved_at', 'finalized_by', 'finalized_at', 'reopened_by', 'reopened_at',
    ];

    protected $casts = [
        'semester_order' => 'integer',
        'policy_snapshot' => 'array',
        'is_stale' => 'boolean',
        'compiled_at' => 'datetime',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'finalized_at' => 'datetime',
        'reopened_at' => 'datetime',
    ];

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function policyVersion(): BelongsTo
    {
        return $this->belongsTo(ResultPolicyVersion::class, 'result_policy_version_id');
    }

    public function semesterResults(): HasMany
    {
        return $this->hasMany(SemesterResult::class);
    }

    /**
     * Newest first.
     */
    public function events(): HasMany
    {
        return $this->hasMany(ResultCompilationEvent::class)->latest('happened_at')->latest('id');
    }

    public function compiler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'compiled_by');
    }

    /**
     * Still only compiled: it can be compiled again, replacing its results.
     */
    public function canBeRecompiled(): bool
    {
        return in_array($this->status, [self::COMPILED, self::REOPENED], true);
    }
}
