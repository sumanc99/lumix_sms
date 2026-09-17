<?php

use App\Models\AcademicSession;
use App\Models\CourseRegistration;
use App\Models\School;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

it('creates the academic_sessions table with expected columns', function () {
    expect(Schema::hasTable('academic_sessions'))->toBeTrue();

    foreach (['school_id', 'name', 'starts_on', 'ends_on', 'is_current'] as $column) {
        expect(Schema::hasColumn('academic_sessions', $column))->toBeTrue("Missing column: {$column}");
    }
});

it('belongs to a school', function () {
    $school = School::factory()->create();
    $academicSession = AcademicSession::factory()->create(['school_id' => $school->id]);

    expect($academicSession->school)->toBeInstanceOf(School::class);
    expect($academicSession->school->id)->toBe($school->id);
});

it('defaults is_current to false', function () {
    $academicSession = AcademicSession::factory()->create();

    expect($academicSession->is_current)->toBeFalse();
});

it('casts starts_on, ends_on, and is_current', function () {
    $academicSession = AcademicSession::factory()->current()->create();

    expect($academicSession->starts_on)->toBeInstanceOf(CarbonInterface::class);
    expect($academicSession->ends_on)->toBeInstanceOf(CarbonInterface::class);
    expect($academicSession->is_current)->toBeTrue();
});

it('prevents two sessions with the same name in the same school', function () {
    $school = School::factory()->create();
    AcademicSession::factory()->create(['school_id' => $school->id, 'name' => '2025/2026 - First Semester']);

    expect(fn () => AcademicSession::factory()->create([
        'school_id' => $school->id,
        'name' => '2025/2026 - First Semester',
    ]))->toThrow(QueryException::class);
});

it('allows the same session name across different schools', function () {
    $schoolA = School::factory()->create();
    $schoolB = School::factory()->create();

    AcademicSession::factory()->create(['school_id' => $schoolA->id, 'name' => '2025/2026 - First Semester']);
    AcademicSession::factory()->create(['school_id' => $schoolB->id, 'name' => '2025/2026 - First Semester']);

    expect(AcademicSession::where('name', '2025/2026 - First Semester')->count())->toBe(2);
});

it('is deleted when its parent school is deleted', function () {
    $school = School::factory()->create();
    $academicSession = AcademicSession::factory()->create(['school_id' => $school->id]);

    $school->delete();

    expect(AcademicSession::where('id', $academicSession->id)->exists())->toBeFalse();
});

it('has many course registrations', function () {
    $academicSession = AcademicSession::factory()->create();

    CourseRegistration::factory()->count(2)->create(['academic_session_id' => $academicSession->id]);

    expect($academicSession->courseRegistrations)->toHaveCount(2);
    expect($academicSession->courseRegistrations->first())->toBeInstanceOf(CourseRegistration::class);
});

it('only allows mass assignment on fillable fields', function () {
    $school = School::factory()->create();

    $academicSession = AcademicSession::create([
        'school_id' => $school->id,
        'name' => '2025/2026 - First Semester',
        'starts_on' => '2025-09-01',
        'ends_on' => '2026-01-31',
        'is_current' => true,
    ]);

    expect($academicSession->name)->toBe('2025/2026 - First Semester');
    expect($academicSession->school_id)->toBe($school->id);
});
