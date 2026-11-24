<?php

namespace App\Models;

use App\Actions\Results\Engine\GradeBand;
use App\Actions\Results\Engine\GradingScale;
use App\Actions\Results\Engine\RoundingMode;
use App\Actions\Results\Engine\Scaled;
use Database\Factories\GradingSchemeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * How a school turns course totals into grades and grade points, and CGPAs
 * into classes. Values and bands are only written through SaveGradingScheme,
 * which checks them.
 */
class GradingScheme extends Model
{
    /** @use HasFactory<GradingSchemeFactory> */
    use HasFactory;

    public const LOCKED_MESSAGE = 'Results or opening balances have been worked out with this grading scheme, so its values can no longer change (they must stay the same). Create a new scheme and use it in a new policy version.';

    protected $fillable = [
        'school_id', 'name', 'course_total_score', 'score_precision', 'score_rounding', 'max_grade_point',
        'result_decimals', 'result_rounding', 'template_key', 'confirmed_by', 'confirmed_at',
    ];

    protected $casts = [
        'score_precision' => 'integer',
        'result_decimals' => 'integer',
        'confirmed_at' => 'datetime',
    ];

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /**
     * Lowest scores first.
     */
    public function bands(): HasMany
    {
        return $this->hasMany(GradingSchemeBand::class)->orderBy('position');
    }

    public function classificationBands(): HasMany
    {
        return $this->hasMany(ClassificationBand::class)->orderBy('kind')->orderBy('position');
    }

    public function policyVersions(): HasMany
    {
        return $this->hasMany(ResultPolicyVersion::class);
    }

    /**
     * Results (not discarded) have been compiled, or opening balances checked,
     * with a policy version using it, so its values can no longer change:
     * what was worked out with them must stay the same. Until then, even a
     * scheme in force can be corrected. To change it after, use a new scheme
     * in a new policy version.
     */
    public function isLocked(): bool
    {
        $versions = $this->policyVersions()->select('id');

        return ResultCompilation::query()->whereIn('result_policy_version_id', $versions)->where('status', '!=', ResultCompilation::DISCARDED)->exists()
            || OpeningBalance::query()->whereIn('result_policy_version_id', $versions)->exists();
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /**
     * Someone has confirmed the school checked every value; only then can a
     * result policy use it.
     */
    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }

    /**
     * The scheme as the engine sees it: frozen values, no database.
     */
    public function toScale(): GradingScale
    {
        return new GradingScale(
            courseTotal: Scaled::parse((string) $this->course_total_score, Scaled::SCORE),
            scorePrecision: $this->score_precision,
            scoreRounding: RoundingMode::from($this->score_rounding),
            maxGradePoint: Scaled::parse((string) $this->max_grade_point, Scaled::POINT),
            resultDecimals: $this->result_decimals,
            resultRounding: RoundingMode::from($this->result_rounding),
            bands: $this->bands->map(fn (GradingSchemeBand $band): GradeBand => new GradeBand(
                label: $band->label,
                minScore: Scaled::parse((string) $band->min_score, Scaled::SCORE),
                maxScore: Scaled::parse((string) $band->max_score, Scaled::SCORE),
                gradePoint: Scaled::parse((string) $band->grade_point, Scaled::POINT),
                isPass: $band->is_pass,
                remark: $band->remark,
            ))->all(),
        );
    }
}
