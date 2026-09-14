<?php

use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('creates the courses table with expected columns', function () {
    expect(Schema::hasTable('courses'))->toBeTrue();

    foreach (['school_id', 'department_id', 'code', 'title', 'credit_units', 'is_cbt'] as $column) {
        expect(Schema::hasColumn('courses', $column))->toBeTrue("Missing column: {$column}");
    }
});

it('allows the same course code in different schools', function () {
    $schoolA = School::factory()->create();
    $schoolB = School::factory()->create();
    $facultyA = Faculty::factory()->create(['school_id' => $schoolA->id]);
    $facultyB = Faculty::factory()->create(['school_id' => $schoolB->id]);
    $deptA = Department::factory()->create(['school_id' => $schoolA->id, 'faculty_id' => $facultyA->id]);
    $deptB = Department::factory()->create(['school_id' => $schoolB->id, 'faculty_id' => $facultyB->id]);

    DB::table('courses')->insert([
        'school_id' => $schoolA->id,
        'department_id' => $deptA->id,
        'code' => 'CSC301',
        'title' => 'Data Structures',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('courses')->insert([
        'school_id' => $schoolB->id,
        'department_id' => $deptB->id,
        'code' => 'CSC301',
        'title' => 'Data Structures',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(DB::table('courses')->where('code', 'CSC301')->count())->toBe(2);
});

it('prevents duplicate course codes within the same school', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id]);

    DB::table('courses')->insert([
        'school_id' => $school->id,
        'department_id' => $department->id,
        'code' => 'CSC301',
        'title' => 'Data Structures',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('courses')->insert([
        'school_id' => $school->id,
        'department_id' => $department->id,
        'code' => 'CSC301',
        'title' => 'Data Structures Repeat',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(Illuminate\Database\QueryException::class);
});

it('defaults credit_units to 0 and is_cbt to false', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id]);

    DB::table('courses')->insert([
        'school_id' => $school->id,
        'department_id' => $department->id,
        'code' => 'CSC302',
        'title' => 'Algorithms',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('courses')->where('code', 'CSC302')->first();

    expect($row->credit_units)->toBe(0)
        ->and((bool) $row->is_cbt)->toBeFalse();
});

it('deletes courses when the parent school is deleted', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id]);

    DB::table('courses')->insert([
        'school_id' => $school->id,
        'department_id' => $department->id,
        'code' => 'CSC303',
        'title' => 'Operating Systems',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $school->delete();

    expect(DB::table('courses')->where('school_id', $school->id)->count())->toBe(0);
});

it('deletes courses when the parent department is deleted', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id]);

    DB::table('courses')->insert([
        'school_id' => $school->id,
        'department_id' => $department->id,
        'code' => 'CSC304',
        'title' => 'Networks',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $department->delete();

    expect(DB::table('courses')->where('department_id', $department->id)->count())->toBe(0);
});