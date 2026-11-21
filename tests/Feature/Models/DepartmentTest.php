<?php

use App\Models\Faculty;
use App\Models\School;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('creates the departments table with expected columns', function () {
    expect(Schema::hasTable('departments'))->toBeTrue();

    foreach (['school_id', 'faculty_id', 'name', 'code'] as $column) {
        expect(Schema::hasColumn('departments', $column))->toBeTrue("Missing column: {$column}");
    }
});

it('allows the same department name in different schools', function () {
    $schoolA = School::factory()->create();
    $schoolB = School::factory()->create();
    $facultyA = Faculty::factory()->create(['school_id' => $schoolA->id]);
    $facultyB = Faculty::factory()->create(['school_id' => $schoolB->id]);

    DB::table('departments')->insert([
        'school_id' => $schoolA->id,
        'faculty_id' => $facultyA->id,
        'name' => 'Computer Science',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('departments')->insert([
        'school_id' => $schoolB->id,
        'faculty_id' => $facultyB->id,
        'name' => 'Computer Science',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(DB::table('departments')->where('name', 'Computer Science')->count())->toBe(2);
});

it('prevents duplicate department names for the same programme within a school', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);

    DB::table('departments')->insert([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
        'name' => 'Computer Science',
        'programme_type' => 'degree',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('departments')->insert([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
        'name' => 'Computer Science',
        'programme_type' => 'degree',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('deletes departments when the parent school is deleted', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);

    DB::table('departments')->insert([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
        'name' => 'Computer Science',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $school->delete();

    expect(DB::table('departments')->where('school_id', $school->id)->count())->toBe(0);
});

it('deletes departments when the parent faculty is deleted', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);

    DB::table('departments')->insert([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
        'name' => 'Computer Science',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $faculty->delete();

    expect(DB::table('departments')->where('faculty_id', $faculty->id)->count())->toBe(0);
});
