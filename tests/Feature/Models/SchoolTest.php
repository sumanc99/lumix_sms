<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// ensure tables have needed columns
it('creates the schools table with expected columns', function () {
    expect(Schema::hasTable('schools'))->toBeTrue();

    foreach (['name', 'slug', 'short_name', 'address', 'email', 'phone', 'logo_path', 'is_active'] as $column) {
        expect(Schema::hasColumn('schools', $column))->toBeTrue("Missing column: {$column}");
    }
});

// ensure slug is unique
it('enforces unique slugs', function () {
    DB::table('schools')->insert([
        'name' => 'Springfield High',
        'slug' => 'springfield-high',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('schools')->insert([
        'name' => 'Springfield High 2',
        'slug' => 'springfield-high',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(Illuminate\Database\QueryException::class);
});

// insert and validate if it works
it('allows a minimal insert with sensible defaults and nulls', function () {
    DB::table('schools')->insert([
        'name' => 'Minimal School',
        'slug' => 'minimal-school',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $row = DB::table('schools')->where('slug', 'minimal-school')->first();

    expect((bool)$row->is_active)->toBeTrue()
        ->and($row->short_name)->toBeNull()
        ->and($row->address)->toBeNull()
        ->and($row->email)->toBeNull()
        ->and($row->phone)->toBeNull()
        ->and($row->logo_path)->toBeNull();
});

it('factory creates a valid school', function () {
    $school = \App\Models\School::factory()->create();

    expect($school->slug)->not->toBeNull();
});