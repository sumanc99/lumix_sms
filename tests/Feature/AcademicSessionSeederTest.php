<?php

use App\Models\AcademicSession;
use App\Models\School;
use Database\Seeders\AcademicSessionSeeder;

it('gives every school three semesters with exactly one current', function () {
    $schools = School::factory()->count(2)->create();

    $this->seed(AcademicSessionSeeder::class);

    foreach ($schools as $school) {
        $sessions = AcademicSession::where('school_id', $school->id)->get();
        $current = $sessions->where('is_current', true);

        expect($sessions)->toHaveCount(3)
            ->and($current)->toHaveCount(1)
            ->and($current->first()->name)->toBe('2026/2027 - First Semester')
            ->and($current->first()->semester)->toBe('first')
            ->and($sessions->pluck('semester')->unique()->sort()->values()->all())->toBe(['first', 'second']);
    }
});

it('can be re-run without duplicates and keeps a current session the school already chose', function () {
    $school = School::factory()->create();
    $chosen = AcademicSession::factory()->current()->create(['school_id' => $school->id, 'name' => '2024/2025 - First Semester']);

    $this->seed(AcademicSessionSeeder::class);
    $this->seed(AcademicSessionSeeder::class);

    expect(AcademicSession::where('school_id', $school->id)->count())->toBe(4)
        ->and(AcademicSession::where('school_id', $school->id)->where('is_current', true)->pluck('id')->all())->toBe([$chosen->id]);
});
