<?php

namespace App\Actions\Results;

use App\Models\GradingScheme;
use App\Models\PromotionRuleSet;
use App\Models\ResultPolicy;
use App\Models\ResultPolicyVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * A whole policy from a template in one step: the policy for the chosen scope
 * (if it doesn't exist yet), and a draft version using the school's copy of
 * the template's grading scheme and promotion rules (copied now if the school
 * has none), with the template's settings. Nothing is confirmed or activated.
 */
class CreateResultPolicyFromTemplate
{
    /**
     * The template's settings; every one is for the school to check.
     */
    public const SETTINGS = [
        'repeat_policy' => 'latest',
        'missing_score_policy' => 'incomplete',
        'max_moderation_delta' => '0',
        'failed_electives_outstanding' => true,
    ];

    public function __construct(
        private readonly CreateGradingSchemeFromTemplate $schemes,
        private readonly CreatePromotionRuleSetFromTemplate $ruleSets,
        private readonly SaveResultPolicyVersion $versions,
    ) {}

    /**
     * @throws InvalidArgumentException when the template or scope is unknown
     */
    public function handle(int $schoolId, string $templateKey, string $scopeKey, User $user): ResultPolicyVersion
    {
        if (! array_key_exists($templateKey, GradingSchemeTemplates::all())) {
            throw new InvalidArgumentException("Unknown template: {$templateKey}.");
        }

        if (! array_key_exists($scopeKey, ResultPolicy::scopeOptions())) {
            throw new InvalidArgumentException("Unknown policy scope: {$scopeKey}.");
        }

        return DB::transaction(function () use ($schoolId, $templateKey, $scopeKey, $user): ResultPolicyVersion {
            $policy = ResultPolicy::query()->firstOrCreate(
                ['school_id' => $schoolId, 'scope_key' => $scopeKey],
                ['programme_type' => $scopeKey === ResultPolicy::DEFAULT_SCOPE ? null : $scopeKey],
            );

            $scheme = GradingScheme::query()->where('school_id', $schoolId)->where('template_key', $templateKey)->latest('id')->first()
                ?? $this->schemes->handle($schoolId, $templateKey, $user);

            $ruleSet = PromotionRuleSet::query()->where('school_id', $schoolId)->where('template_key', $templateKey)->latest('id')->first()
                ?? $this->ruleSets->handle($schoolId, $templateKey, $user);

            return $this->versions->handle($policy, null, [
                ...self::SETTINGS,
                'grading_scheme_id' => $scheme->id,
                'promotion_rule_set_id' => $ruleSet->id,
            ], $user);
        });
    }
}
