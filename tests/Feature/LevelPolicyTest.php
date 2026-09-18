<?php

use App\Models\Level;
use App\Models\Role;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;

function adminFor(School $school): User
{
    $user = User::factory()->create(['school_id' => $school->id]);
    $user->roles()->attach(Role::firstOrCreate(['name' => 'Admin']));

    return $user;
}

it('lets an admin manage only levels of their own school', function () {
    $school = School::factory()->create();
    $ownLevel = Level::factory()->create(['school_id' => $school->id]);
    $foreignLevel = Level::factory()->create();
    $admin = adminFor($school);

    expect(Gate::forUser($admin)->allows('update', $ownLevel))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('delete', $ownLevel))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('view', $foreignLevel))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('update', $foreignLevel))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('delete', $foreignLevel))->toBeFalse();
});

it('denies non-admin users access to levels', function () {
    $school = School::factory()->create();
    $level = Level::factory()->create(['school_id' => $school->id]);
    $lecturer = User::factory()->create(['school_id' => $school->id]);

    expect(Gate::forUser($lecturer)->allows('viewAny', Level::class))->toBeFalse()
        ->and(Gate::forUser($lecturer)->allows('update', $level))->toBeFalse();
});

it('only reports students of the same school as using a level', function () {
    $school = School::factory()->create();
    $level = Level::factory()->create(['school_id' => $school->id, 'code' => '100L']);

    $otherSchool = School::factory()->create();
    Level::factory()->create(['school_id' => $otherSchool->id, 'code' => '100L']);
    Student::factory()->create(['school_id' => $otherSchool->id, 'level' => '100L']);
    expect($level->hasStudents())->toBeFalse();

    Student::factory()->create(['school_id' => $school->id, 'level' => '100L']);
    expect($level->hasStudents())->toBeTrue();
});

it('enforces level uniqueness per school in the database', function () {
    $schoolA = School::factory()->create();
    $schoolB = School::factory()->create();
    $attributes = ['code' => '100L', 'name' => '100 Level', 'sort_order' => 100];

    Level::factory()->create($attributes + ['school_id' => $schoolA->id]);
    Level::factory()->create($attributes + ['school_id' => $schoolB->id]);

    expect(Level::where('code', '100L')->count())->toBe(2)
        ->and(fn () => Level::factory()->create($attributes + ['school_id' => $schoolA->id]))
        ->toThrow(QueryException::class)
        ->and(fn () => Level::factory()->create(['code' => '100X', 'name' => '100 Level', 'school_id' => $schoolA->id]))
        ->toThrow(QueryException::class);
});

it('rejects a student level that does not belong to the student\'s school', function () {
    $school = School::factory()->create();
    $otherSchool = School::factory()->create();
    Level::factory()->create(['school_id' => $otherSchool->id, 'code' => '100L']);

    expect(fn () => Student::factory()->create(['school_id' => $school->id, 'level' => '100L']))
        ->toThrow(QueryException::class);

    expect(Student::factory()->create(['school_id' => $school->id, 'level' => null]))->toBeInstanceOf(Student::class);
});

it('refuses to delete a level that students still use, but deleting the school works', function () {
    $school = School::factory()->create();
    $level = Level::factory()->create(['school_id' => $school->id, 'code' => '100L']);
    Student::factory()->create(['school_id' => $school->id, 'level' => '100L']);

    expect(fn () => $level->delete())->toThrow(QueryException::class);

    $school->delete();

    expect(Level::count())->toBe(0)->and(Student::count())->toBe(0);
});
