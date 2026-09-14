<?php

use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;
use App\Models\Student;
use App\Models\User;

it('has many faculties', function () {
    $school = School::factory()->create();
    Faculty::factory()->count(3)->create(['school_id' => $school->id]);

    expect($school->faculties)->toHaveCount(3);
    expect($school->faculties->first())->toBeInstanceOf(Faculty::class);
});

it('has many departments', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);

    Department::factory()->count(2)->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    expect($school->departments)->toHaveCount(2);
    expect($school->departments->first())->toBeInstanceOf(Department::class);
});

it('has many users', function () {
    $school = School::factory()->create();
    User::factory()->staff()->count(2)->create(['school_id' => $school->id]);

    expect($school->users)->toHaveCount(2);
    expect($school->users->first())->toBeInstanceOf(User::class);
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

    expect($school->students)->toHaveCount(4);
    expect($school->students->first())->toBeInstanceOf(Student::class);
});

it('has many courses', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    Course::factory()->count(3)->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
    ]);

    expect($school->courses)->toHaveCount(3);
    expect($school->courses->first())->toBeInstanceOf(Course::class);
});

it('casts is_active to boolean', function () {
    $school = School::factory()->create(['is_active' => 1]);

    expect($school->is_active)->toBeTrue();
    expect($school->is_active)->toBeBool();
});

it('deletes related records when the school is deleted', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);
    Student::factory()->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
    ]);
    User::factory()->staff()->create(['school_id' => $school->id]);
    Course::factory()->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
    ]);

    $school->delete();

    expect(Faculty::where('school_id', $school->id)->count())->toBe(0);
    expect(Department::where('school_id', $school->id)->count())->toBe(0);
    expect(Student::where('school_id', $school->id)->count())->toBe(0);
    expect(User::where('school_id', $school->id)->count())->toBe(0);
    expect(Course::where('school_id', $school->id)->count())->toBe(0);
});