<?php

use App\Models\Department;
use App\Models\Faculty;
use App\Models\School;

it('belongs to a school', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);

    expect($faculty->school)->toBeInstanceOf(School::class);
    expect($faculty->school->id)->toBe($school->id);
});

it('has many departments', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);

    Department::factory()->count(3)->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    expect($faculty->departments)->toHaveCount(3);
    expect($faculty->departments->first())->toBeInstanceOf(Department::class);
});

it('deletes its departments when the faculty is deleted', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);

    Department::factory()->create([
        'school_id' => $school->id,
        'faculty_id' => $faculty->id,
    ]);

    $faculty->delete();

    expect(Department::where('faculty_id', $faculty->id)->count())->toBe(0);
});

it('is deleted when its parent school is deleted', function () {
    $school = School::factory()->create();
    $faculty = Faculty::factory()->create(['school_id' => $school->id]);

    $school->delete();

    expect(Faculty::where('id', $faculty->id)->exists())->toBeFalse();
});

it('only allows mass assignment on fillable fields', function () {
    $school = School::factory()->create();

    $faculty = Faculty::create([
        'school_id' => $school->id,
        'name' => 'Faculty of Science',
    ]);

    expect($faculty->name)->toBe('Faculty of Science');
    expect($faculty->school_id)->toBe($school->id);
});