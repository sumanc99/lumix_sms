<?php

use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('creates the students table with expected columns', function () {
    expect(Schema::hasTable('students'))->toBeTrue();

    foreach (['school_id', 'department_id', 'matric_number', 'name', 'email', 'password', 'level', 'email_verified_at'] as $column) {
        expect(Schema::hasColumn('students', $column))->toBeTrue("Missing column: {$column}");
    }
});

it('prevents duplicate matric numbers', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    DB::table('students')->insert([
        'school_id' => $school->id,
        'department_id' => $department->id,
        'matric_number' => 'LUM/2026/001',
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('students')->insert([
        'school_id' => $school->id,
        'department_id' => $department->id,
        'matric_number' => 'LUM/2026/001',
        'name' => 'John Smith',
        'email' => 'john@example.com',
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(Illuminate\Database\QueryException::class);
});

it('prevents duplicate emails', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    DB::table('students')->insert([
        'school_id' => $school->id,
        'department_id' => $department->id,
        'matric_number' => 'LUM/2026/001',
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('students')->insert([
        'school_id' => $school->id,
        'department_id' => $department->id,
        'matric_number' => 'LUM/2026/002',
        'name' => 'John Smith',
        'email' => 'jane@example.com',
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(Illuminate\Database\QueryException::class);
});

it('allows level to be nullable', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    DB::table('students')->insert([
        'school_id' => $school->id,
        'department_id' => $department->id,
        'matric_number' => 'LUM/2026/003',
        'name' => 'No Level Student',
        'email' => 'nolevel@example.com',
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('students')->where('matric_number', 'LUM/2026/003')->first();

    expect($row->level)->toBeNull();
});

it('deletes students when the parent school is deleted', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    DB::table('students')->insert([
        'school_id' => $school->id,
        'department_id' => $department->id,
        'matric_number' => 'LUM/2026/004',
        'name' => 'Cascade Test',
        'email' => 'cascade@example.com',
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $school->delete();

    expect(DB::table('students')->where('school_id', $school->id)->count())->toBe(0);
});

it('deletes students when the parent department is deleted', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    DB::table('students')->insert([
        'school_id' => $school->id,
        'department_id' => $department->id,
        'matric_number' => 'LUM/2026/005',
        'name' => 'Cascade Test 2',
        'email' => 'cascade2@example.com',
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $department->delete();

    expect(DB::table('students')->where('department_id', $department->id)->count())->toBe(0);
});