<?php

namespace App\Actions\Results;

use App\Actions\Results\Engine\ClassBand;
use App\Actions\Results\Engine\PolicySnapshot;
use App\Actions\Results\Engine\PromotionRuleSnapshot;
use App\Actions\Results\Engine\Scaled;
use App\Models\ClassificationBand;
use App\Models\PromotionRule;
use App\Models\PromotionRuleCriterion;
use App\Models\ResultPolicy;
use App\Models\ResultPolicyVersion;

/**
 * Which policy version governs a school's results for a programme in an
 * academic year: the programme's own policy if it has an active version in
 * force that year, otherwise the school default's. A version is in force from
 * its year until the year of a later active version of the same policy.
 */
class ResolveResultPolicy
{
    public function version(int $schoolId, ?string $programmeType, string $academicYear): ?ResultPolicyVersion
    {
        $year = ResultPolicyVersion::startYear($academicYear);

        foreach (array_filter([$programmeType, ResultPolicy::DEFAULT_SCOPE]) as $scope) {
            $version = ResultPolicyVersion::query()
                ->whereHas('policy', fn ($query) => $query->where('school_id', $schoolId)->where('scope_key', $scope))
                ->where('status', ResultPolicyVersion::ACTIVE)
                ->where('effective_from_year', '<=', $year)
                ->orderByDesc('effective_from_year')
                ->first();

            if ($version !== null) {
                return $version;
            }
        }

        return null;
    }

    /**
     * The governing version, frozen for the engine; null when no policy is in
     * force for that programme and year.
     */
    public function snapshot(int $schoolId, ?string $programmeType, string $academicYear): ?PolicySnapshot
    {
        $version = $this->version($schoolId, $programmeType, $academicYear);

        return $version === null ? null : $this->freeze($version);
    }

    public function freeze(ResultPolicyVersion $version): PolicySnapshot
    {
        $scheme = $version->gradingScheme;

        return new PolicySnapshot(
            versionId: $version->id,
            policyId: $version->result_policy_id,
            scope: $version->policy->scope_key,
            versionNumber: $version->version_number,
            effectiveFromAcademicYear: (string) $version->effective_from_academic_year,
            scale: $scheme->toScale(),
            classes: $scheme->classificationBands()->get()->map(fn (ClassificationBand $class): ClassBand => new ClassBand(
                kind: $class->kind,
                label: $class->label,
                minCgpa: Scaled::parse((string) $class->min_cgpa, Scaled::POINT),
                maxCgpa: Scaled::parse((string) $class->max_cgpa, Scaled::POINT),
            ))->all(),
            promotionRules: $version->promotionRuleSet->rules()->with('criteria')->get()->map(fn (PromotionRule $rule): PromotionRuleSnapshot => new PromotionRuleSnapshot(
                outcome: $rule->outcome,
                levelMovement: $rule->level_movement,
                setsAcademicStatus: $rule->sets_academic_status,
                criteria: $rule->criteria->sortBy('criterion')->mapWithKeys(fn (PromotionRuleCriterion $criterion): array => [$criterion->criterion => $criterion->value])->all(),
            ))->all(),
            repeatPolicy: $version->repeat_policy,
            missingScorePolicy: $version->missing_score_policy,
            maxModerationDelta: Scaled::parse((string) $version->max_moderation_delta, Scaled::SCORE),
            failedElectivesOutstanding: $version->failed_electives_outstanding,
        );
    }
}
