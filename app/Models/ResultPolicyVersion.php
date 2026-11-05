<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One version of a result policy. A draft can be edited; once activated for
 * an academic year it is in force from that year until a later active
 * version's year, and is never edited again. Activating another version for
 * the same year retires it.
 */
class ResultPolicyVersion extends Model
{
    public const DRAFT = 'draft';

    public const ACTIVE = 'active';

    public const RETIRED = 'retired';

    public const STATUSES = [
        self::DRAFT => 'Draft',
        self::ACTIVE => 'Active',
        self::RETIRED => 'Retired',
    ];

    /**
     * Which attempt at a course counts when a student takes it more than once.
     */
    public const REPEAT_POLICIES = [
        'latest' => 'The latest attempt',
        'highest' => 'The best attempt',
        'all_attempts' => 'Every attempt',
    ];

    /**
     * What a missing mark means when results are compiled.
     */
    public const MISSING_SCORE_POLICIES = [
        'incomplete' => 'Result is incomplete (compiling is refused until it is entered)',
        'fail' => 'Counts as 0 (a fail)',
    ];

    protected $fillable = [
        'school_id', 'result_policy_id', 'version_number', 'status', 'effective_from_academic_year', 'effective_from_year',
        'grading_scheme_id', 'promotion_rule_set_id', 'repeat_policy', 'missing_score_policy', 'max_moderation_delta',
        'failed_electives_outstanding', 'created_by', 'activated_by', 'activated_at', 'retired_at',
    ];

    protected $casts = [
        'version_number' => 'integer',
        'effective_from_year' => 'integer',
        'failed_electives_outstanding' => 'boolean',
        'activated_at' => 'datetime',
        'retired_at' => 'datetime',
    ];

    public function policy(): BelongsTo
    {
        return $this->belongsTo(ResultPolicy::class, 'result_policy_id');
    }

    public function gradingScheme(): BelongsTo
    {
        return $this->belongsTo(GradingScheme::class);
    }

    public function promotionRuleSet(): BelongsTo
    {
        return $this->belongsTo(PromotionRuleSet::class);
    }

    public function activator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by');
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    /**
     * "2026/2027" => 2026.
     */
    public static function startYear(string $academicYear): int
    {
        return (int) substr($academicYear, 0, 4);
    }
}
