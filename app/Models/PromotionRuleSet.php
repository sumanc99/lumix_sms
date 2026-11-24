<?php

namespace App\Models;

use Database\Factories\PromotionRuleSetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The ordered rules that decide a student's outcome at the end of a year.
 * Rules are only written through SavePromotionRuleSet, which checks them.
 */
class PromotionRuleSet extends Model
{
    /** @use HasFactory<PromotionRuleSetFactory> */
    use HasFactory;

    public const LOCKED_MESSAGE = 'Results or promotions have been worked out with these promotion rules, so they can no longer change (decisions made with them must stay the same). Create a new rule set and use it in a new policy version.';

    protected $fillable = ['school_id', 'name', 'template_key', 'confirmed_by', 'confirmed_at'];

    protected $casts = [
        'confirmed_at' => 'datetime',
    ];

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /**
     * In the order they are tried.
     */
    public function rules(): HasMany
    {
        return $this->hasMany(PromotionRule::class)->orderBy('position');
    }

    public function policyVersions(): HasMany
    {
        return $this->hasMany(ResultPolicyVersion::class);
    }

    /**
     * Results (not discarded) have been compiled, or promotions worked out,
     * with a policy version using it, so its rules can no longer change:
     * decisions made with them must stay the same. Until then, even a rule
     * set in force can be corrected. To change it after, use a new rule set
     * in a new policy version.
     */
    public function isLocked(): bool
    {
        $versions = $this->policyVersions()->select('id');

        return ResultCompilation::query()->whereIn('result_policy_version_id', $versions)->where('status', '!=', ResultCompilation::DISCARDED)->exists()
            || PromotionDecision::query()->whereIn('result_policy_version_id', $versions)->exists();
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }
}
