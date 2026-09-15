<?php

use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;

it('belongs to a school', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    $course = Course::factory()->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
    ]);

    expect($course->school)->toBeInstanceOf(School::class);
    expect($course->school->id)->toBe($school->id);
});

it('belongs to a department', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    $course = Course::factory()->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
    ]);

    expect($course->department)->toBeInstanceOf(Department::class);
    expect($course->department->id)->toBe($department->id);
});

it('casts is_cbt to boolean', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    $course = Course::factory()->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
        'is_cbt' => 1,
    ]);

    expect($course->is_cbt)->toBeTrue();
    expect($course->is_cbt)->toBeBool();
});

it('defaults is_cbt to false via factory', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    $course = Course::factory()->create([
        'school_id' => $school->id,
        'department_id' => $department->id,
    ]);

    expect($course->is_cbt)->toBeFalse();
});

it('only mass assigns fillable fields', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);
    $department = Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    $course = Course::create([
        'school_id' => $school->id,
        'department_id' => $department->id,
        'code' => 'CSC301',
        'title' => 'Data Structures',
        'credit_units' => 3,
        'is_cbt' => true,
    ]);

    expect($course->code)->toBe('CSC301');
    expect($course->title)->toBe('Data Structures');
    expect($course->credit_units)->toBe(3);
    expect($course->is_cbt)->toBeTrue();
});