<?php

namespace App\Actions\Results\Engine;

/**
 * Everything results are worked out with, frozen from one active policy
 * version: the grading scale, classes, promotion rules and the policy's
 * settings. No database, so a batch can store it (toArray(), hash()) and be
 * recomputed exactly the same later, whatever changes afterwards.
 */
final readonly class PolicySnapshot
{
    /**
     * @param  array<int, ClassBand>  $classes
     * @param  array<int, PromotionRuleSnapshot>  $promotionRules  in the order they are tried
     * @param  int  $maxModerationDelta  at Scaled::SCORE
     */
    public function __construct(
        public int $versionId,
        public int $policyId,
        public string $scope,
        public int $versionNumber,
        public string $effectiveFromAcademicYear,
        public GradingScale $scale,
        public array $classes,
        public array $promotionRules,
        public string $repeatPolicy,
        public string $missingScorePolicy,
        public int $maxModerationDelta,
        public bool $failedElectivesOutstanding,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'version_id' => $this->versionId,
            'policy_id' => $this->policyId,
            'scope' => $this->scope,
            'version_number' => $this->versionNumber,
            'effective_from_academic_year' => $this->effectiveFromAcademicYear,
            'scale' => [
                'course_total' => $this->scale->courseTotal,
                'score_precision' => $this->scale->scorePrecision,
                'score_rounding' => $this->scale->scoreRounding->value,
                'max_grade_point' => $this->scale->maxGradePoint,
                'result_decimals' => $this->scale->resultDecimals,
                'result_rounding' => $this->scale->resultRounding->value,
                'bands' => array_map(fn (GradeBand $band): array => [$band->label, $band->minScore, $band->maxScore, $band->gradePoint, $band->isPass, $band->remark], $this->scale->bands),
            ],
            'classes' => array_map(fn (ClassBand $class): array => [$class->kind, $class->label, $class->minCgpa, $class->maxCgpa], $this->classes),
            'promotion_rules' => array_map(fn (PromotionRuleSnapshot $rule): array => [$rule->outcome, $rule->levelMovement, $rule->setsAcademicStatus, $rule->criteria], $this->promotionRules),
            'repeat_policy' => $this->repeatPolicy,
            'missing_score_policy' => $this->missingScorePolicy,
            'max_moderation_delta' => $this->maxModerationDelta,
            'failed_electives_outstanding' => $this->failedElectivesOutstanding,
        ];
    }

    /**
     * The snapshot a batch stored (toArray()), back as the engine uses it.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $scale = $data['scale'];

        return new self(
            versionId: $data['version_id'],
            policyId: $data['policy_id'],
            scope: $data['scope'],
            versionNumber: $data['version_number'],
            effectiveFromAcademicYear: $data['effective_from_academic_year'],
            scale: new GradingScale(
                courseTotal: $scale['course_total'],
                scorePrecision: $scale['score_precision'],
                scoreRounding: RoundingMode::from($scale['score_rounding']),
                maxGradePoint: $scale['max_grade_point'],
                resultDecimals: $scale['result_decimals'],
                resultRounding: RoundingMode::from($scale['result_rounding']),
                bands: array_map(fn (array $band): GradeBand => new GradeBand(...$band), $scale['bands']),
            ),
            classes: array_map(fn (array $class): ClassBand => new ClassBand(...$class), $data['classes']),
            promotionRules: array_map(fn (array $rule): PromotionRuleSnapshot => new PromotionRuleSnapshot(...$rule), $data['promotion_rules']),
            repeatPolicy: $data['repeat_policy'],
            missingScorePolicy: $data['missing_score_policy'],
            maxModerationDelta: $data['max_moderation_delta'],
            failedElectivesOutstanding: $data['failed_electives_outstanding'],
        );
    }

    /**
     * Same values, same hash: shows whether a stored batch was worked out with
     * exactly these rules.
     */
    public function hash(): string
    {
        return hash('sha256', json_encode($this->toArray(), JSON_THROW_ON_ERROR));
    }
}
