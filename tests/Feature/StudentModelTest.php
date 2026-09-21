<?php

use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\Student;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Hash;

it('belongs to a school', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    $student = Student::factory()->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
    ]);

    expect($student->school)->toBeInstanceOf(School::class);
    expect($student->school->id)->toBe($school->id);
});

it('belongs to a department', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    $student = Student::factory()->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
    ]);

    expect($student->department)->toBeInstanceOf(Department::class);
    expect($student->department->id)->toBe($department->id);
});

it('casts email_verified_at to a datetime', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    $student = Student::factory()->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
        'email_verified_at' => now(),
    ]);

    expect($student->email_verified_at)->toBeInstanceOf(CarbonInterface::class);
});

it('hides password and remember_token when serialized', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    $student = Student::factory()->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
    ]);

    $array = $student->toArray();

    expect($array)->not->toHaveKey('password');
    expect($array)->not->toHaveKey('remember_token');
});

it('automatically hashes the password via cast', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    $student = Student::factory()->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
        'password' => 'plain-text-password',
    ]);

    expect($student->password)->not->toBe('plain-text-password');
    expect(Hash::check('plain-text-password', $student->password))->toBeTrue();
});
