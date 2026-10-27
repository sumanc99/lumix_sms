<?php

use App\Models\Level;
use App\Models\LevelProgrammeTypeChange;
use App\Models\School;
use Illuminate\Support\Facades\Log;

/**
 * A school with the client's ladder: 100L-500L then D1-D3, none typed yet.
 */
function schoolWithMixedLevels(): School
{
    $school = School::factory()->create();

    foreach (['100L', '200L', '300L', '400L', '500L', 'D1', 'D2', 'D3'] as $position => $code) {
        Level::create(['school_id' => $school->id, 'code' => $code, 'name' => "Level {$code}", 'sort_order' => $position + 1]);
    }

    return $school;
}

/**
 * @return array<string, ?string> level code => programme type
 */
function programmeTypes(School $school): array
{
    return Level::query()->where('school_id', $school->id)->pluck('programme_type', 'code')->all();
}

$clientMap = ['--map' => ['100L,200L,300L,400L,500L=degree', 'D1,D2,D3=diploma']];

it('previews the change on a dry run and saves nothing', function () use ($clientMap) {
    $school = schoolWithMixedLevels();

    $this->artisan('lumix:set-level-programme-types', ['school' => $school->id, '--dry-run' => true] + $clientMap)
        ->expectsOutputToContain('DRY RUN')
        ->expectsOutputToContain('8 level(s) would change.')
        ->assertSuccessful();

    expect(array_filter(programmeTypes($school)))->toBe([])
        ->and(LevelProgrammeTypeChange::count())->toBe(0);
});

it('sets the mapped levels, records who did it, and logs each change', function () {
    Log::spy();
    $school = schoolWithMixedLevels();

    $this->artisan('lumix:set-level-programme-types', [
        'school' => $school->slug,
        '--map' => ['100L,200L=degree', 'D1=diploma'],
        '--by' => 'Registry officer',
    ])->assertSuccessful();

    expect(programmeTypes($school))->toBe([
        '100L' => 'degree', '200L' => 'degree', '300L' => null, '400L' => null,
        '500L' => null, 'D1' => 'diploma', 'D2' => null, 'D3' => null,
    ]);

    $change = LevelProgrammeTypeChange::query()->where('level_code', 'D1')->sole();

    expect(LevelProgrammeTypeChange::count())->toBe(3)
        ->and($change->school_id)->toBe($school->id)
        ->and($change->old_programme_type)->toBeNull()
        ->and($change->new_programme_type)->toBe('diploma')
        ->and($change->changed_by)->toBe('Registry officer')
        ->and($change->source)->toBe(LevelProgrammeTypeChange::SOURCE_CONSOLE)
        ->and($change->changed_at)->not->toBeNull();

    Log::shouldHaveReceived('info')->times(3)->withArgs(fn (string $message): bool => $message === 'Level programme type changed');
});

it('leaves other schools\' levels alone', function () use ($clientMap) {
    $school = schoolWithMixedLevels();
    $other = schoolWithMixedLevels();

    $this->artisan('lumix:set-level-programme-types', ['school' => $school->id, '--by' => 'Admin'] + $clientMap)->assertSuccessful();

    expect(array_filter(programmeTypes($other)))->toBe([]);
});

it('stops without changing anything when a code is not one of the school\'s levels', function () {
    $school = schoolWithMixedLevels();

    $this->artisan('lumix:set-level-programme-types', ['school' => $school->id, '--map' => ['100L,ND1=degree'], '--by' => 'Admin'])
        ->expectsOutputToContain('no level with code: ND1')
        ->assertFailed();

    expect(array_filter(programmeTypes($school)))->toBe([])
        ->and(LevelProgrammeTypeChange::count())->toBe(0);
});

it('keeps a value that is already set unless forced', function () {
    $school = schoolWithMixedLevels();
    Level::query()->where('school_id', $school->id)->where('code', 'D1')->update(['programme_type' => 'degree']);

    $this->artisan('lumix:set-level-programme-types', ['school' => $school->id, '--map' => ['D1=diploma'], '--by' => 'Admin'])
        ->expectsOutputToContain('Use --force to overwrite it')
        ->assertSuccessful();

    expect(programmeTypes($school)['D1'])->toBe('degree')
        ->and(LevelProgrammeTypeChange::count())->toBe(0);

    $this->artisan('lumix:set-level-programme-types', ['school' => $school->id, '--map' => ['D1=diploma'], '--by' => 'Admin', '--force' => true])
        ->assertSuccessful();

    $change = LevelProgrammeTypeChange::query()->sole();

    expect(programmeTypes($school)['D1'])->toBe('diploma')
        ->and($change->old_programme_type)->toBe('degree')
        ->and($change->new_programme_type)->toBe('diploma');
});

it('does not record a level that already has the mapped value', function () {
    $school = schoolWithMixedLevels();
    Level::query()->where('school_id', $school->id)->where('code', '100L')->update(['programme_type' => 'degree']);

    $this->artisan('lumix:set-level-programme-types', ['school' => $school->id, '--map' => ['100L=degree'], '--by' => 'Admin'])
        ->assertSuccessful();

    expect(LevelProgrammeTypeChange::count())->toBe(0);
});

it('refuses a real run without --by', function () use ($clientMap) {
    $school = schoolWithMixedLevels();

    $this->artisan('lumix:set-level-programme-types', ['school' => $school->id] + $clientMap)
        ->expectsOutputToContain('--by')
        ->assertFailed();

    expect(array_filter(programmeTypes($school)))->toBe([]);
});

it('refuses an unknown programme type, a level listed twice, or a malformed map', function (array $maps) {
    $school = schoolWithMixedLevels();

    $this->artisan('lumix:set-level-programme-types', ['school' => $school->id, '--map' => $maps, '--by' => 'Admin'])
        ->assertFailed();

    expect(array_filter(programmeTypes($school)))->toBe([]);
})->with([
    'unknown type' => [['100L=hnd']],
    'listed twice' => [['100L=degree', '100L=diploma']],
    'no type' => [['100L']],
]);
