<?php

namespace App\Console\Commands;

use App\Actions\SetLevelProgrammeTypes;
use App\Models\School;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Fills in the programme type of a school's existing levels from an explicit
 * mapping, e.g.
 *
 *   php artisan lumix:set-level-programme-types 14 \
 *       --map="100L,200L,300L,400L,500L=degree" --map="D1,D2,D3=diploma" --dry-run
 *
 * Run it with --dry-run first: that prints what would change and saves
 * nothing. A real run needs --by, since a console command has no signed-in
 * user to record.
 */
#[Signature('lumix:set-level-programme-types
    {school : The school\'s id or slug}
    {--map=* : Level codes and their programme type, as "CODE1,CODE2=degree" (repeatable)}
    {--dry-run : Show what would change without saving anything}
    {--force : Also overwrite levels that already have a different programme type}
    {--by= : Who is running this, recorded with every change (required unless --dry-run)}')]
#[Description('Set the programme type (degree or diploma) of a school\'s levels from an explicit mapping')]
class SetLevelProgrammeTypesCommand extends Command
{
    public function handle(SetLevelProgrammeTypes $setter): int
    {
        $schoolKey = (string) $this->argument('school');
        $school = School::query()->where('slug', $schoolKey)->first()
            ?? (ctype_digit($schoolKey) ? School::query()->find((int) $schoolKey) : null);

        if (! $school) {
            $this->error("No school with id or slug \"{$schoolKey}\".");

            return self::FAILURE;
        }

        try {
            $mapping = $this->parseMapping($this->option('map'));
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');
        $by = trim((string) $this->option('by'));

        if (! $dryRun && $by === '') {
            $this->error('Say who is running this with --by="Name", or use --dry-run to preview.');

            return self::FAILURE;
        }

        try {
            $rows = $dryRun
                ? $setter->plan($school, $mapping, $force)
                : $setter->apply($school, $mapping, $by, $force);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->line(($dryRun ? 'DRY RUN - nothing is saved. ' : '')."Levels of {$school->name} (id {$school->id}):");
        $this->table(
            ['Code', 'Name', 'Current', 'New', 'Action', 'Students', 'Courses', 'Registrations'],
            array_map(fn (array $row): array => [
                $row['level']->code,
                $row['level']->name,
                $row['current'] ?? '(not set)',
                $row['new'] ?? '',
                $row['action'] === SetLevelProgrammeTypes::NOT_MAPPED && $row['current'] === null ? 'left unset' : $row['action'],
                $row['students'],
                $row['courses'],
                $row['registrations'],
            ], $rows),
        );

        foreach ($rows as $row) {
            if ($row['action'] === SetLevelProgrammeTypes::SKIPPED) {
                $this->warn("{$row['level']->code} is already {$row['current']}; kept. Use --force to overwrite it.");
            }

            if ($row['action'] === SetLevelProgrammeTypes::OVERWRITE && $row['students'] + $row['courses'] + $row['registrations'] > 0) {
                $this->warn("{$row['level']->code} is in use and changes from {$row['current']} to {$row['new']}: its students and courses may no longer match their departments' programme.");
            }
        }

        $changes = count(array_filter($rows, fn (array $row): bool => in_array($row['action'], [SetLevelProgrammeTypes::SET, SetLevelProgrammeTypes::OVERWRITE], true)));
        $unset = count(array_filter($rows, fn (array $row): bool => $row['current'] === null && $row['new'] === null));

        $this->info($dryRun ? "{$changes} level(s) would change." : "{$changes} level(s) changed, recorded as by \"{$by}\".");

        if ($unset > 0) {
            $this->warn("{$unset} level(s) of this school still have no programme type.");
        }

        return self::SUCCESS;
    }

    /**
     * Turns ["100L,200L=degree", "D1=diploma"] into [100L => degree, 200L => degree, D1 => diploma].
     *
     * @param  array<int, string|null>  $maps
     * @return array<string, string>
     *
     * @throws InvalidArgumentException on a malformed entry or a level listed twice
     */
    protected function parseMapping(array $maps): array
    {
        if ($maps === []) {
            throw new InvalidArgumentException('Give at least one --map="CODE1,CODE2=degree".');
        }

        $mapping = [];

        foreach ($maps as $map) {
            $map = (string) $map;

            if (substr_count($map, '=') !== 1) {
                throw new InvalidArgumentException("Can't read --map=\"{$map}\": expected \"CODE1,CODE2=degree\".");
            }

            [$codes, $type] = array_map('trim', explode('=', $map));
            $codes = array_values(array_filter(array_map('trim', explode(',', $codes)), fn (string $code): bool => $code !== ''));

            if ($codes === [] || $type === '') {
                throw new InvalidArgumentException("Can't read --map=\"{$map}\": expected \"CODE1,CODE2=degree\".");
            }

            foreach ($codes as $code) {
                if (array_key_exists($code, $mapping)) {
                    throw new InvalidArgumentException("Level {$code} is listed more than once.");
                }

                $mapping[$code] = strtolower($type);
            }
        }

        return $mapping;
    }
}
