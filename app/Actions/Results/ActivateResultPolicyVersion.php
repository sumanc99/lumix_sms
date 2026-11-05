<?php

namespace App\Actions\Results;

use App\Models\ResultPolicyVersion;
use App\Models\Student;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Puts a draft version in force from an academic year (it then governs both
 * semesters and that year's promotion, until a later active version's year).
 * Only confirmed grading schemes and rule sets can be used. Another active
 * version of the same policy for the same year is retired. From then on the
 * version, and the scheme and rule set it uses, can't change.
 */
class ActivateResultPolicyVersion
{
    /**
     * @throws DomainException when it can't be activated, saying why
     */
    public function handle(ResultPolicyVersion $version, string $academicYear, User $user): ResultPolicyVersion
    {
        $academicYear = trim($academicYear);

        if (! Student::isAcademicYear($academicYear)) {
            throw new DomainException('Write the academic year as two consecutive years, e.g. 2026/2027.');
        }

        return DB::transaction(function () use ($version, $academicYear, $user): ResultPolicyVersion {
            ResultPolicyVersion::query()->where('result_policy_id', $version->result_policy_id)->lockForUpdate()->get();
            $version->refresh();

            if (! $version->isDraft()) {
                throw new DomainException('Only a draft version can be activated.');
            }

            $problems = array_filter([
                $version->gradingScheme->isConfirmed() ? null : "The grading scheme \"{$version->gradingScheme->name}\" hasn't been confirmed yet.",
                $version->promotionRuleSet->isConfirmed() ? null : "The promotion rules \"{$version->promotionRuleSet->name}\" haven't been confirmed yet.",
            ]);

            if ($problems !== []) {
                throw new DomainException(implode(' ', $problems).' Confirm them before activating.');
            }

            $year = ResultPolicyVersion::startYear($academicYear);
            $this->ensureNoFinalizedResults($version, $year);

            $replaced = ResultPolicyVersion::query()
                ->where('result_policy_id', $version->result_policy_id)
                ->where('status', ResultPolicyVersion::ACTIVE)
                ->where('effective_from_year', $year)
                ->get();

            $replaced->each->update(['status' => ResultPolicyVersion::RETIRED, 'retired_at' => now()]);

            $version->update([
                'status' => ResultPolicyVersion::ACTIVE,
                'effective_from_academic_year' => $academicYear,
                'effective_from_year' => $year,
                'activated_by' => $user->id,
                'activated_at' => now(),
            ]);

            $this->markAffectedResultsStale($version, $year);

            Log::info('Result policy version activated', [
                'school_id' => $version->school_id,
                'result_policy_id' => $version->result_policy_id,
                'version_id' => $version->id,
                'version_number' => $version->version_number,
                'from' => $academicYear,
                'retired_version_ids' => $replaced->modelKeys(),
                'activated_by' => $user->id,
            ]);

            return $version;
        });
    }

    /**
     * Phase 3 hook: refuse when results of an affected year (this one, up to
     * the next active version's) are already finalized. There are no
     * compiled results yet, so nothing can be finalized.
     *
     * @throws DomainException
     */
    protected function ensureNoFinalizedResults(ResultPolicyVersion $version, int $year): void {}

    /**
     * Phase 3 hook: unfinalized results of the affected years were worked out
     * with the old rules and must be recompiled. There are none yet.
     */
    protected function markAffectedResultsStale(ResultPolicyVersion $version, int $year): void {}
}
