<?php

use App\Models\AcademicSession;
use App\Models\Department;
use App\Models\Level;
use App\Models\ProgressionPath;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;

/**
 * Degree 100L-300L, Diploma D1-D2 and one level with no type yet.
 */
function pathSchool(): School
{
    $school = School::factory()->create();

    foreach ([['100L', 'degree'], ['200L', 'degree'], ['300L', 'degree'], ['D1', 'diploma'], ['D2', 'diploma'], ['X1', null]] as $position => [$code, $type]) {
        Level::create(['school_id' => $school->id, 'code' => $code, 'name' => $code, 'programme_type' => $type, 'sort_order' => $position + 1]);
    }

    return $school;
}

it('numbers the levels in order and makes only the last one final', function () {
    $path = ProgressionPath::factory()->create(['school_id' => pathSchool()->id]);

    $path->setLevels(['100L', '200L', '300L']);

    expect($path->levels->map->only(['level_code', 'position', 'is_final'])->all())->toBe([
        ['level_code' => '100L', 'position' => 1, 'is_final' => false],
        ['level_code' => '200L', 'position' => 2, 'is_final' => false],
        ['level_code' => '300L', 'position' => 3, 'is_final' => true],
    ]);

    $path->setLevels(['100L', '200L']);

    expect($path->fresh()->levels->map->only(['level_code', 'position', 'is_final'])->all())->toBe([
        ['level_code' => '100L', 'position' => 1, 'is_final' => false],
        ['level_code' => '200L', 'position' => 2, 'is_final' => true],
    ])->and($path->firstLevelCode())->toBe('100L');
});

it('refuses a level list that is empty, repeats a level, or has levels it may not hold', function (array $codes, string $problem) {
    $path = ProgressionPath::factory()->create(['school_id' => pathSchool()->id]);
    $path->setLevels(['100L']);

    expect(fn () => $path->setLevels($codes))->toThrow(InvalidArgumentException::class, $problem)
        ->and($path->levelCodes())->toBe(['100L']);
})->with([
    'empty' => [[], 'Add at least one level.'],
    'repeated' => [['100L', '200L', '100L'], 'Each level can appear only once: 100L.'],
    'other programme' => [['100L', 'D1'], 'Only Degree levels can be on a Degree path: D1.'],
    'level without a type' => [['100L', 'X1'], 'Only Degree levels can be on a Degree path: X1.'],
    'unknown level' => [['100L', 'Z9'], 'This school has no level with code: Z9.'],
]);

it('does not accept another school\'s levels', function () {
    pathSchool();
    $path = ProgressionPath::factory()->create(['school_id' => School::factory()->create()->id]);

    expect(fn () => $path->setLevels(['100L']))->toThrow(InvalidArgumentException::class, 'This school has no level with code: 100L.');
});

it('counts a level on a path as in use, so it can be neither retyped nor deleted', function () {
    $school = pathSchool();
    ProgressionPath::factory()->diploma()->create(['school_id' => $school->id])->setLevels(['D1', 'D2']);
    $level = Level::query()->where('school_id', $school->id)->where('code', 'D2')->sole();

    expect($level->isInUse())->toBeTrue()
        ->and($level->canChangeProgrammeTypeTo('degree'))->toBeFalse()
        ->and(fn () => $level->delete())->toThrow(QueryException::class);

    $this->artisan('lumix:set-level-programme-types', ['school' => $school->id, '--map' => ['D2=degree'], '--force' => true, '--by' => 'Admin'])
        ->expectsOutputToContain('progression path')
        ->assertFailed();

    expect($level->fresh()->programme_type)->toBe('diploma');
});

it('lets a department follow only a path of its own programme', function () {
    $school = pathSchool();
    $degreePath = ProgressionPath::factory()->create(['school_id' => $school->id]);
    $diplomaPath = ProgressionPath::factory()->diploma()->create(['school_id' => $school->id]);
    $department = Department::factory()->create(['school_id' => $school->id, 'programme_type' => 'degree']);

    $department->update(['progression_path_id' => $degreePath->id]);

    expect($department->fresh()->progressionPath->is($degreePath))->toBeTrue()
        ->and(fn () => $department->update(['progression_path_id' => $diplomaPath->id]))
        ->toThrow(DomainException::class, Department::PATH_PROGRAMME_MISMATCH_MESSAGE);
});

it('does not let a department use another school\'s path', function () {
    $path = ProgressionPath::factory()->create(['school_id' => pathSchool()->id]);
    $department = Department::factory()->create(['school_id' => School::factory()->create()->id, 'programme_type' => 'degree']);

    expect(fn () => $department->update(['progression_path_id' => $path->id]))->toThrow(DomainException::class);
});

it('keeps a path departments follow, and fixes its programme type once it has levels', function () {
    $school = pathSchool();
    $path = ProgressionPath::factory()->create(['school_id' => $school->id]);
    $path->setLevels(['100L']);
    Department::factory()->create(['school_id' => $school->id, 'programme_type' => 'degree', 'progression_path_id' => $path->id]);
    $admin = User::factory()->create(['school_id' => $school->id, 'role' => UserRole::Admin]);

    expect(Gate::forUser($admin)->inspect('delete', $path)->message())->toBe(ProgressionPath::IN_USE_MESSAGE)
        ->and(fn () => $path->update(['programme_type' => 'diploma']))->toThrow(DomainException::class, ProgressionPath::PROGRAMME_TYPE_LOCKED_MESSAGE);

    $unused = ProgressionPath::factory()->create(['school_id' => $school->id]);

    expect(Gate::forUser($admin)->allows('delete', $unused))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('update', ProgressionPath::factory()->create()))->toBeFalse();
});

it('fills in the entry level and year of a new student on the first level of their path', function () {
    $school = pathSchool();
    AcademicSession::factory()->current()->create(['school_id' => $school->id, 'academic_year' => '2026/2027']);
    $path = ProgressionPath::factory()->create(['school_id' => $school->id]);
    $path->setLevels(['100L', '200L', '300L']);
    $department = Department::factory()->create(['school_id' => $school->id, 'programme_type' => 'degree', 'progression_path_id' => $path->id]);
    $student = fn (array $attributes) => Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id, ...$attributes]);

    expect($student(['level' => '100L'])->only(['entry_level_code', 'entry_academic_year']))
        ->toBe(['entry_level_code' => '100L', 'entry_academic_year' => '2026/2027'])
        // direct entry: left for the Admin
        ->and($student(['level' => '200L'])->only(['entry_level_code', 'entry_academic_year']))
        ->toBe(['entry_level_code' => null, 'entry_academic_year' => null])
        // what the Admin typed is kept
        ->and($student(['level' => '100L', 'entry_academic_year' => '2025/2026'])->entry_academic_year)->toBe('2025/2026');
});
