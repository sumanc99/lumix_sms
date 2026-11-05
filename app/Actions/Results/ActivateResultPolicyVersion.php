<?php

namespace App\Actions\Results;

use App\Models\ResultCompilation;
use App\Models\ResultCompilationEvent;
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
 * version, and the scheme and rule set it uses, can't change. Refused when
 * it would change finalized results; results not finalized yet that it
 * changes are marked out of date.
 */
class ActivateResultPolicyVersion
{
    public function __construct(private readonly ResolveResultPolicy $policies) {}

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

            $stale = $this->applyToCompiledResults($version, $year, $user);

            Log::info('Result policy version activated', [
                'school_id' => $version->school_id,
                'result_policy_id' => $version->result_policy_id,
                'version_id' => $version->id,
                'version_number' => $version->version_number,
                'from' => $academicYear,
                'retired_version_ids' => $replaced->modelKeys(),
                'batches_marked_stale' => $stale,
                'activated_by' => $user->id,
            ]);

            return $version;
        });
    }

    /**
     * Compiled results from that year on whose rules this activation changes:
     * finalized ones refuse it (rolling everything back), the rest are marked
     * out of date so they are compiled again with the new rules.
     *
     * @return array<int, int> ids of the batches marked out of date
     *
     * @throws DomainException listing finalized results it would change
     */
    protected function applyToCompiledResults(ResultPolicyVersion $version, int $year, User $user): array
    {
        $affected = ResultCompilation::query()
            ->where('school_id', $version->school_id)
            ->where('semester_order', '>=', $year * 10)
            ->where('status', '!=', ResultCompilation::DISCARDED)
            ->with(['academicSession', 'department'])
            ->get()
            ->filter(fn (ResultCompilation $batch): bool => $this->policies->version($batch->school_id, $batch->department->programme_type, (string) $batch->academicSession->academic_year)?->id !== $batch->result_policy_version_id);

        $finalized = $affected->where('status', ResultCompilation::FINALIZED);

        if ($finalized->isNotEmpty()) {
            throw new DomainException('Finalized results would change: '.$finalized->map(fn (ResultCompilation $batch): string => "{$batch->department->name} {$batch->level_code}, {$batch->academicSession->name}")->implode('; ').'. Reopen them first, or activate this version from a later academic year.');
        }

        foreach ($affected as $batch) {
            $batch->update(['is_stale' => true]);
            ResultCompilationEvent::create([
                'result_compilation_id' => $batch->id,
                'event' => 'marked_stale',
                'by' => $user->name,
                'user_id' => $user->id,
                'note' => "Result policy v{$version->version_number} activated from {$version->effective_from_academic_year}.",
                'happened_at' => now(),
            ]);
        }

        return $affected->modelKeys();
    }
}
