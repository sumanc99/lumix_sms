<?php

use App\Models\School;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('creates the faculties table with expected columns', function () {
    expect(Schema::hasTable('faculties'))->toBeTrue();

    foreach (['school_id', 'name', 'programme_type'] as $column) {
        expect(Schema::hasColumn('faculties', $column))->toBeTrue("Missing column: {$column}");
    }
});

it('allows the same faculty name in different schools', function () {
    $schoolA = School::factory()->create();
    $schoolB = School::factory()->create();

    DB::table('faculties')->insert([
        'school_id' => $schoolA->id,
        'name' => 'Faculty of Computing',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // same name, different school — should NOT throw
    DB::table('faculties')->insert([
        'school_id' => $schoolB->id,
        'name' => 'Faculty of Computing',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(DB::table('faculties')->where('name', 'Faculty of Computing')->count())->toBe(2);
});

it('prevents duplicate faculty names within the same school and programme', function () {
    $school = School::factory()->create();

    DB::table('faculties')->insert([
        'school_id' => $school->id,
        'name' => 'Faculty of Computing',
        'programme_type' => 'degree',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('faculties')->insert([
        'school_id' => $school->id,
        'name' => 'Faculty of Computing',
        'programme_type' => 'degree',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('allows the same faculty name for different programmes within the same school', function () {
    $school = School::factory()->create();

    DB::table('faculties')->insert([
        'school_id' => $school->id,
        'name' => 'Faculty of Computing',
        'programme_type' => 'degree',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('faculties')->insert([
        'school_id' => $school->id,
        'name' => 'Faculty of Computing',
        'programme_type' => 'diploma',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(DB::table('faculties')->where('school_id', $school->id)->where('name', 'Faculty of Computing')->count())->toBe(2);
});

it('deletes faculties when the parent school is deleted', function () {
    $school = School::factory()->create();

    DB::table('faculties')->insert([
        'school_id' => $school->id,
        'name' => 'Faculty of Computing',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $school->delete();

    expect(DB::table('faculties')->where('school_id', $school->id)->count())->toBe(0);
});
