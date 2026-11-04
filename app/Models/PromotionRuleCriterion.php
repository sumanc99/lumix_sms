<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One condition of a promotion rule, e.g. min_cgpa = "1.00". Values are
 * stored as text in a normalised form (see ValidatePromotionRuleSet).
 */
class PromotionRuleCriterion extends Model
{
    /**
     * Every criterion a rule can use: key => [label, kind]. Kinds: point (a
     * CGPA, up to 2 decimals), units (a whole number), percent (0-100, up to
     * 2 decimals), courses (course codes), outcome (one of
     * PromotionRule::OUTCOMES). No "every semester finalized" criterion:
     * promotion is only worked out once every semester of the year is.
     */
    public const CRITERIA = [
        'min_cgpa' => ['CGPA at least', 'point'],
        'min_earned_units' => ['Units passed at least', 'units'],
        'min_earned_ratio' => ['% of units taken that were passed, at least', 'percent'],
        'max_failed_courses' => ['Failed courses at most', 'units'],
        'max_outstanding_units' => ['Outstanding units at most', 'units'],
        'must_pass_courses' => ['Has passed these courses', 'courses'],
        'previous_session_outcome' => ['Last year\'s outcome was', 'outcome'],
    ];

    protected $table = 'promotion_rule_criteria';

    protected $fillable = ['school_id', 'promotion_rule_id', 'criterion', 'value'];

    public function rule(): BelongsTo
    {
        return $this->belongsTo(PromotionRule::class, 'promotion_rule_id');
    }
}
