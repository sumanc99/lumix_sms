<?php

namespace App\Actions\Results;

use App\Actions\Results\Engine\Scaled;
use App\Models\GradingScheme;
use App\Models\PromotionRuleSet;
use App\Models\ResultPolicy;
use App\Models\ResultPolicyVersion;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Creates a new draft version of a policy, or edits one. Only drafts can be
 * edited: a version that is or was in force is changed by duplicating it.
 */
class SaveResultPolicyVersion
{
    public const NOT_DRAFT_MESSAGE = 'Only a draft version can be edited. Duplicate this version as a new draft, change that, and activate it.';

    /**
     * @param  array<string, mixed>  $data  grading_scheme_id, promotion_rule_set_id, repeat_policy, missing_score_policy, max_moderation_delta, failed_electives_outstanding
     *
     * @throws InvalidArgumentException listing every problem
     * @throws DomainException when the version is not a draft
     */
    public function handle(ResultPolicy $policy, ?ResultPolicyVersion $version, array $data, User $user): ResultPolicyVersion
    {
        if ($version !== null && ! $version->isDraft()) {
            throw new DomainException(self::NOT_DRAFT_MESSAGE);
        }

        $problems = [];

        if (! GradingScheme::query()->where('school_id', $policy->school_id)->whereKey($data['grading_scheme_id'] ?? null)->exists()) {
            $problems[] = 'Choose one of this school\'s grading schemes.';
        }

        if (! PromotionRuleSet::query()->where('school_id', $policy->school_id)->whereKey($data['promotion_rule_set_id'] ?? null)->exists()) {
            $problems[] = 'Choose one of this school\'s promotion rule sets.';
        }

        if (! array_key_exists((string) ($data['repeat_policy'] ?? ''), ResultPolicyVersion::REPEAT_POLICIES)) {
            $problems[] = 'Choose which attempt counts when a course is repeated.';
        }

        if (! array_key_exists((string) ($data['missing_score_policy'] ?? ''), ResultPolicyVersion::MISSING_SCORE_POLICIES)) {
            $problems[] = 'Choose what a missing mark means.';
        }

        try {
            $delta = Scaled::parse((string) ($data['max_moderation_delta'] ?? '0'), Scaled::SCORE);

            if ($delta > Scaled::parse('100', Scaled::SCORE) || ! Scaled::hasAtMostDecimals($delta, Scaled::SCORE, 2)) {
                throw new InvalidArgumentException;
            }
        } catch (InvalidArgumentException) {
            $problems[] = 'The largest moderation must be a mark from 0 to 100 with at most 2 decimals.';
        }

        if ($problems !== []) {
            throw new InvalidArgumentException(implode(' ', $problems));
        }

        return DB::transaction(function () use ($policy, $version, $data, $user): ResultPolicyVersion {
            $version ??= new ResultPolicyVersion([
                'school_id' => $policy->school_id,
                'result_policy_id' => $policy->id,
                'version_number' => (int) ResultPolicyVersion::query()->where('result_policy_id', $policy->id)->lockForUpdate()->max('version_number') + 1,
                'status' => ResultPolicyVersion::DRAFT,
                'created_by' => $user->id,
            ]);

            $version->fill([
                'grading_scheme_id' => (int) $data['grading_scheme_id'],
                'promotion_rule_set_id' => (int) $data['promotion_rule_set_id'],
                'repeat_policy' => (string) $data['repeat_policy'],
                'missing_score_policy' => (string) $data['missing_score_policy'],
                'max_moderation_delta' => (string) ($data['max_moderation_delta'] ?? '0'),
                'failed_electives_outstanding' => (bool) ($data['failed_electives_outstanding'] ?? false),
            ])->save();

            return $version;
        });
    }
}
