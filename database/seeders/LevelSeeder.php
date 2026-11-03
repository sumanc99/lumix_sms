<?php

namespace Database\Seeders;

use App\Models\Level;
use App\Models\School;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;

class LevelSeeder extends Seeder
{
    /**
     * Default academic levels given to every school.
     *
     * @var array<int, array{code: string, name: string, programme_type: string, sort_order: int}>
     */
    public const DEFAULT_LEVELS = [
        ['code' => '100L', 'name' => '100 Level', 'programme_type' => 'degree', 'sort_order' => 100],
        ['code' => '200L', 'name' => '200 Level', 'programme_type' => 'degree', 'sort_order' => 200],
        ['code' => '300L', 'name' => '300 Level', 'programme_type' => 'degree', 'sort_order' => 300],
        ['code' => '400L', 'name' => '400 Level', 'programme_type' => 'degree', 'sort_order' => 400],
        ['code' => '500L', 'name' => '500 Level', 'programme_type' => 'degree', 'sort_order' => 500],
    ];

    /**
     * Default levels for every school. Safe to re-run; existing levels are updated in place,
     * except their programme type, which only changes through the audited command or screens.
     */
    public function run(): void
    {
        School::query()->each(fn (School $school) => static::seedSchool($school));
    }

    public static function seedSchool(School $school): void
    {
        foreach (self::DEFAULT_LEVELS as $level) {
            $existing = Level::query()->where('school_id', $school->id)->where('code', $level['code'])->first();

            if ($existing !== null) {
                $existing->update(Arr::except($level, ['programme_type']));

                continue;
            }

            Level::create($level + ['school_id' => $school->id]);
        }
    }
}
