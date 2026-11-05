<?php

namespace App\Actions\Results;

use App\Models\ResultPolicyVersion;
use App\Models\User;

/**
 * Starts a new draft from any version, with the same settings, so a policy in
 * force can be changed without touching the version results were worked out
 * with.
 */
class DuplicateResultPolicyVersion
{
    public function __construct(private readonly SaveResultPolicyVersion $save) {}

    public function handle(ResultPolicyVersion $version, User $user): ResultPolicyVersion
    {
        return $this->save->handle($version->policy, null, $version->only([
            'grading_scheme_id', 'promotion_rule_set_id', 'repeat_policy', 'missing_score_policy', 'max_moderation_delta', 'failed_electives_outstanding',
        ]), $user);
    }
}
