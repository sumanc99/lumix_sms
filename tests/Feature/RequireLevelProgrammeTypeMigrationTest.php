<?php

use App\Models\Level;
use App\Models\School;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function requireProgrammeTypeMigration(): object
{
    return require database_path('migrations/2026_11_04_112835_make_programme_type_required_on_levels_table.php');
}

it('refuses to make the programme type required while any level is empty, naming them, and changes nothing', function () {
    $migration = requireProgrammeTypeMigration();
    $migration->down();

    $school = School::factory()->create(['name' => 'Hope Rising']);
    Level::create(['school_id' => $school->id, 'code' => '100L', 'name' => '100 Level', 'programme_type' => 'degree', 'sort_order' => 1]);
    $empty = Level::create(['school_id' => $school->id, 'code' => 'D1', 'name' => 'Diploma 1', 'programme_type' => null, 'sort_order' => 2]);

    expect(fn () => $migration->up())->toThrow(RuntimeException::class, "Hope Rising (id {$school->id}): D1");

    // still optional: another empty level can be saved
    Level::create(['school_id' => $school->id, 'code' => 'D2', 'name' => 'Diploma 2', 'programme_type' => null, 'sort_order' => 3]);

    Level::query()->whereNull('programme_type')->update(['programme_type' => 'diploma']);
    $migration->up();

    expect($empty->fresh()->programme_type)->toBe('diploma')
        ->and(fn () => DB::table('levels')->insert(['school_id' => $school->id, 'code' => 'D3', 'name' => 'Diploma 3', 'sort_order' => 4]))
        ->toThrow(QueryException::class);
});
