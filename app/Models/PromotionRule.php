<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One rule: when all its criteria hold (a rule without criteria always
 * does), the student gets this outcome, moves this way, and may have their
 * academic status changed.
 */
class PromotionRule extends Model
{
    public const OUTCOMES = [
        'promote' => 'Promote',
        'probation' => 'Probation',
        'repeat' => 'Repeat the level',
        'withdraw' => 'Withdraw',
    ];

    /**
     * Where the student goes. On the final level of their path, "next" means
     * graduating only for the promote outcome; any other outcome keeps the
     * student on the final level for another year.
     */
    public const LEVEL_MOVEMENTS = [
        'next' => 'Next level',
        'stay' => 'Same level',
        'none' => 'Leaves (no level)',
    ];

    /**
     * Statuses a rule may set; null keeps the student's status as it is.
     */
    public const SETS_STATUSES = [
        Student::WITHDRAWN => 'Withdrawn',
    ];

    protected $fillable = ['school_id', 'promotion_rule_set_id', 'position', 'outcome', 'level_movement', 'sets_academic_status'];

    protected $casts = [
        'position' => 'integer',
    ];

    public function ruleSet(): BelongsTo
    {
        return $this->belongsTo(PromotionRuleSet::class, 'promotion_rule_set_id');
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(PromotionRuleCriterion::class);
    }
}
