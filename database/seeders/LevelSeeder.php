<?php

namespace Database\Seeders;

use App\Models\Level;
use App\Models\School;
use Illuminate\Database\Seeder;

class LevelSeeder extends Seeder
{
    /**
     * Default academic levels given to every school.
     *
     * @var array<int, array{code: string, name: string, sort_order: int}>
     */
    public const DEFAULT_LEVELS = [
        ['code' => '100L', 'name' => '100 Level', 'sort_order' => 100],
        ['code' => '200L', 'name' => '200 Level', 'sort_order' => 200],
        ['code' => '300L', 'name' => '300 Level', 'sort_order' => 300],
        ['code' => '400L', 'name' => '400 Level', 'sort_order' => 400],
        ['code' => '500L', 'name' => '500 Level', 'sort_order' => 500],
    ];

    /**
     * Default levels for every school. Safe to re-run; existing levels are updated in place.
     */
    public function run(): void
    {
        School::query()->each(fn (School $school) => static::seedSchool($school));
    }

    public static function seedSchool(School $school): void
    {
        foreach (self::DEFAULT_LEVELS as $level) {
            Level::updateOrCreate(
                ['school_id' => $school->id, 'code' => $level['code']],
                $level,
            );
        }
    }
}
