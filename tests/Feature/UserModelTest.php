<?php

use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Hash;

it('belongs to a school', function () {
    $school = School::factory()->create();
    $user = User::factory()->staff()->create(['school_id' => $school->id]);

    expect($user->school)->toBeInstanceOf(School::class);
    expect($user->school->id)->toBe($school->id);
});

it('belongs to a department', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    $user = User::factory()->staff()->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
    ]);

    expect($user->department)->toBeInstanceOf(Department::class);
    expect($user->department->id)->toBe($department->id);
});

it('has a null school and department when not assigned', function () {
    $user = User::factory()->create();

    expect($user->school)->toBeNull();
    expect($user->department)->toBeNull();
});

it('has the department it heads, if any', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $hod = User::factory()->staff()->create(['school_id' => $school->id]);

    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
        'hod_id' => $hod->id,
    ]);

    expect($hod->headedDepartment)->toBeInstanceOf(Department::class);
    expect($hod->headedDepartment->id)->toBe($department->id);
});

it('has a null headedDepartment when the user is not an hod', function () {
    $user = User::factory()->staff()->create();

    expect($user->headedDepartment)->toBeNull();
});

it('casts is_active to boolean', function () {
    $user = User::factory()->create(['is_active' => 1]);

    expect($user->is_active)->toBeTrue();
    expect($user->is_active)->toBeBool();
});

it('casts email_verified_at to a datetime', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);

    expect($user->email_verified_at)->toBeInstanceOf(CarbonInterface::class);
});

it('hides password and remember_token when serialized', function () {
    $user = User::factory()->create();

    $array = $user->toArray();

    expect($array)->not->toHaveKey('password');
    expect($array)->not->toHaveKey('remember_token');
});

it('automatically hashes the password via cast', function () {
    $user = User::factory()->create(['password' => 'plain-text-password']);

    expect($user->password)->not->toBe('plain-text-password');
    expect(Hash::check('plain-text-password', $user->password))->toBeTrue();
});
