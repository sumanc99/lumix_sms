<?php

use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\Student;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

it('creates the students table with expected columns', function () {
    expect(Schema::hasTable('students'))->toBeTrue();

    foreach (['school_id', 'department_id', 'matric_number', 'name', 'email', 'password', 'level', 'email_verified_at'] as $column) {
        expect(Schema::hasColumn('students', $column))->toBeTrue("Missing column: {$column}");
    }
});

it('allows the same matric number in different departments, faculties and schools', function () {
    $department = Department::factory()->create();
    $otherDepartment = Department::factory()->create([
        'school_id' => $department->school_id,
        'faculty_id' => $department->faculty_id,
    ]);
    $otherSchoolDepartment = Department::factory()->create();

    foreach ([$department, $otherDepartment, $otherSchoolDepartment] as $d) {
        Student::factory()->create([
            'school_id' => $d->school_id,
            'department_id' => $d->id,
            'matric_number' => 'LUM/2026/001',
        ]);
    }

    expect(Student::where('matric_number', 'LUM/2026/001')->count())->toBe(3);
});

it('prevents a duplicate matric number within the same school, faculty and department', function () {
    $department = Department::factory()->create();
    $row = fn (string $email): array => [
        'school_id' => $department->school_id,
        'faculty_id' => $department->faculty_id,
        'department_id' => $department->id,
        'matric_number' => 'LUM/2026/001',
        'name' => 'Jane Doe',
        'email' => $email,
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ];

    DB::table('students')->insert($row('jane@example.com'));

    // raw insert: no model, no validation - only the database constraint stands in the way
    expect(fn () => DB::table('students')->insert($row('john@example.com')))
        ->toThrow(QueryException::class);
});

it('derives a student\'s faculty from the department and follows it when the department moves', function () {
    $department = Department::factory()->create();
    $student = Student::factory()->create(['school_id' => $department->school_id, 'department_id' => $department->id]);

    expect($student->faculty_id)->toBe($department->faculty_id);

    $newFaculty = Faculty::factory()->create(['school_id' => $department->school_id]);
    $department->update(['faculty_id' => $newFaculty->id]);

    expect($student->fresh()->faculty_id)->toBe($newFaculty->id);
});

it('validates matric numbers per department on create and update', function () {
    $department = Department::factory()->create();
    $otherDepartment = Department::factory()->create([
        'school_id' => $department->school_id,
        'faculty_id' => $department->faculty_id,
    ]);
    $existing = Student::factory()->create([
        'school_id' => $department->school_id,
        'department_id' => $department->id,
        'matric_number' => 'LUM/2026/001',
    ]);

    $validate = fn (string $matric, Department $in, ?Student $ignoring = null): bool => ! Validator::make(
        ['matric_number' => $matric],
        ['matric_number' => [Student::scopeMatricNumberRule(
            Rule::unique('students', 'matric_number')->ignore($ignoring?->id),
            $in->school_id,
            $in->id,
        )]],
    )->fails();

    expect($validate('LUM/2026/001', $department))->toBeFalse('duplicate on create')
        ->and($validate('LUM/2026/001', $otherDepartment))->toBeTrue('same number, other department')
        ->and($validate('LUM/2026/001', $department, $existing))->toBeTrue('own number on update')
        ->and($validate('LUM/2026/002', $department, $existing))->toBeTrue('new unused number on update');

    $another = Student::factory()->create([
        'school_id' => $department->school_id,
        'department_id' => $department->id,
        'matric_number' => 'LUM/2026/005',
    ]);

    expect($validate('LUM/2026/001', $department, $another))->toBeFalse('update to a number taken in the department');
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
        'faculty_id' => $department->faculty_id,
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
        'faculty_id' => $department->faculty_id,
        'matric_number' => 'LUM/2026/002',
        'name' => 'John Smith',
        'email' => 'jane@example.com',
        'password' => bcrypt('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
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
        'faculty_id' => $department->faculty_id,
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
        'faculty_id' => $department->faculty_id,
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
        'faculty_id' => $department->faculty_id,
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
