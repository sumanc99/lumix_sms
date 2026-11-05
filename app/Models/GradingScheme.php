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

    public const LOCKED_MESSAGE = 'An active result policy uses this grading scheme, so its values can no longer change (results worked out with them must stay the same). Copy it as a new scheme and use the copy in a new policy version.';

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
     * Used by a result policy version that is (or was) in force, so its values
     * can no longer change: results already worked out with them must stay
     * the same. To change them, copy the scheme and use the copy in a new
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
