<?php

use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\Student;
use App\Models\User;

it('belongs to a school', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    expect($department->school)->toBeInstanceOf(School::class);
    expect($department->school->id)->toBe($school->id);
});

it('belongs to a faculty', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    expect($department->faculty)->toBeInstanceOf(Faculty::class);
    expect($department->faculty->id)->toBe($faculty->id);
});

it('belongs to a hod', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $hod = User::factory()->staff()->create(['school_id' => $school->id]);

    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
        'hod_id' => $hod->id,
    ]);

    expect($department->hod)->toBeInstanceOf(User::class);
    expect($department->hod->id)->toBe($hod->id);
});

it('has a null hod when none is assigned', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);

    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    expect($department->hod)->toBeNull();
});

it('has many staff users', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    User::factory()->staff()->count(3)->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
    ]);

    expect($department->users)->toHaveCount(3);
    expect($department->users->first())->toBeInstanceOf(User::class);
});

it('has many students', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    Student::factory()->count(4)->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
    ]);

    expect($department->students)->toHaveCount(4);
    expect($department->students->first())->toBeInstanceOf(Student::class);
});

it('has many courses', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    Course::factory()->count(2)->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
    ]);

    expect($department->courses)->toHaveCount(2);
    expect($department->courses->first())->toBeInstanceOf(Course::class);
});

it('sets hod_id to null when the hod user is deleted, without deleting the department', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $hod = User::factory()->staff()->create(['school_id' => $school->id]);

    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
        'hod_id' => $hod->id,
    ]);

    $hod->delete();
    $department->refresh();

    expect(Department::where('id', $department->id)->exists())->toBeTrue();
    expect($department->hod_id)->toBeNull();
});

it('deletes its students, courses, and staff when the department is deleted', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    Student::factory()->create(['school_id' => $school->id, 'department_id' => $department->id]);
    Course::factory()->create(['school_id' => $school->id, 'department_id' => $department->id]);
    User::factory()->staff()->create(['school_id' => $school->id, 'department_id' => $department->id]);

    $department->delete();

    expect(Student::where('department_id', $department->id)->count())->toBe(0);
    expect(Course::where('department_id', $department->id)->count())->toBe(0);
    expect(User::where('department_id', $department->id)->count())->toBe(0);
});