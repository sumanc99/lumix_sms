<?php

use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('creates the users table with expected columns', function () {
    expect(Schema::hasTable('users'))->toBeTrue();

    foreach (['school_id', 'department_id', 'name', 'email', 'password', 'staff_id', 'gender', 'is_active', 'role'] as $column) {
        expect(Schema::hasColumn('users', $column))->toBeTrue("Missing column: {$column}");
    }
});

it('creates the password_reset_tokens and sessions tables', function () {
    expect(Schema::hasTable('password_reset_tokens'))->toBeTrue();
    expect(Schema::hasTable('sessions'))->toBeTrue();
});

it('prevents duplicate emails', function () {
    DB::table('users')->insert([
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'password' => bcrypt('password'),
        'role' => 'Admin',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('users')->insert([
        'name' => 'John Smith',
        'email' => 'jane@example.com',
        'password' => bcrypt('password'),
        'role' => 'Admin',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('prevents duplicate staff_id but allows it to be null for multiple users', function () {
    DB::table('users')->insert([
        'name' => 'Staff One',
        'email' => 'staff1@example.com',
        'password' => bcrypt('password'),
        'role' => 'Admin',
        'staff_id' => 'LUM-0001',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // duplicate staff_id should fail
    expect(fn () => DB::table('users')->insert([
        'name' => 'Staff Two',
        'email' => 'staff2@example.com',
        'password' => bcrypt('password'),
        'role' => 'Admin',
        'staff_id' => 'LUM-0001',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    // two users with null staff_id should NOT fail (e.g. students)
    DB::table('users')->insert([
        'name' => 'Student One',
        'email' => 'student1@example.com',
        'password' => bcrypt('password'),
        'role' => 'Admin',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    DB::table('users')->insert([
        'name' => 'Student Two',
        'email' => 'student2@example.com',
        'password' => bcrypt('password'),
        'role' => 'Admin',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(DB::table('users')->whereNull('staff_id')->count())->toBe(2);
});

it('only allows male or female for gender', function () {
    expect(fn () => DB::table('users')->insert([
        'name' => 'Invalid Gender',
        'email' => 'invalid@example.com',
        'password' => bcrypt('password'),
        'role' => 'Admin',
        'gender' => 'other',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('defaults is_active to true', function () {
    DB::table('users')->insert([
        'name' => 'Default Active',
        'email' => 'active@example.com',
        'password' => bcrypt('password'),
        'role' => 'Admin',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('users')->where('email', 'active@example.com')->first();

    expect((bool) $row->is_active)->toBeTrue();
});

it('deletes the user when the parent school is deleted', function () {
    $school = School::factory()->create();

    $userId = DB::table('users')->insertGetId([
        'school_id' => $school->id,
        'name' => 'Cascade User',
        'email' => 'cascadeuser@example.com',
        'password' => bcrypt('password'),
        'role' => 'Admin',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $school->delete();

    expect(DB::table('users')->where('id', $userId)->exists())->toBeFalse();
});

it('sets department_id to null when the parent department is deleted', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create(['school_id' => $school->id, 'faculty_id' => $faculty->id]);

    $userId = DB::table('users')->insertGetId([
        'school_id' => $school->id,
        'department_id' => $department->id,
        'name' => 'Null Department User',
        'email' => 'nulldept@example.com',
        'password' => bcrypt('password'),
        'role' => 'Admin',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $department->delete();

    expect(DB::table('users')->where('id', $userId)->value('department_id'))->toBeNull();
});
