<?php

namespace App\Actions;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Lists every level, in any school, that still has no programme type. Used
 * by the migration that makes the type required, so it refuses to run (and
 * says which backfill is missing) instead of failing half-way. Plain queries,
 * not models, so it keeps working as the models change.
 */
class FindLevelsWithoutProgrammeType
{
    /**
     * @return array<int, array{school: string, codes: array<int, string>}> one entry per school, by school name
     */
    public function handle(): array
    {
        return DB::table('levels')
            ->join('schools', 'schools.id', '=', 'levels.school_id')
            ->where(fn ($query) => $query->whereNull('levels.programme_type')->orWhere('levels.programme_type', ''))
            ->orderBy('schools.name')
            ->orderBy('levels.sort_order')
            ->get(['schools.id', 'schools.name', 'levels.code'])
            ->groupBy('id')
            ->map(fn ($levels): array => [
                'school' => "{$levels->first()->name} (id {$levels->first()->id})",
                'codes' => $levels->pluck('code')->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @throws RuntimeException naming every school and level still empty
     */
    public function ensureNone(): void
    {
        $missing = $this->handle();

        if ($missing === []) {
            return;
        }

        $list = implode('; ', array_map(fn (array $entry): string => $entry['school'].': '.implode(', ', $entry['codes']), $missing));

        throw new RuntimeException("These levels still have no programme type, so it can't be made required yet. Nothing was changed. Run lumix:set-level-programme-types for each school first. {$list}");
    }
}
