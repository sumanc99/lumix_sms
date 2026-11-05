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

    public const LOCKED_MESSAGE = 'An active result policy uses these promotion rules, so they can no longer change (decisions made with them must stay the same). Copy them as a new rule set and use the copy in a new policy version.';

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
     * Used by a result policy version that is (or was) in force, so its values
     * can no longer change: results already worked out with them must stay
     * the same. To change them, copy the rule set and use the copy in a new
     * policy version.
     */
    public function isLocked(): bool
    {
        return $this->policyVersions()->where('status', '!=', ResultPolicyVersion::DRAFT)->exists();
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
