<?php

use App\Models\School;
use App\Models\User;
use App\Models\UserRole;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\LumixCollegeSeeder;

it('creates the Super Admin', function () {
    $this->artisan('lumix:install', ['--name' => 'Platform Owner', '--email' => 'owner@lumix.example', '--password' => 'a-Strong-Password-1'])
        ->assertSuccessful();

    $owner = User::where('email', 'owner@lumix.example')->firstOrFail();

    expect($owner->isSuperAdmin())->toBeTrue()
        ->and($owner->role)->toBe(UserRole::SuperAdmin)
        ->and($owner->school_id)->toBeNull()
        ->and($owner->is_active)->toBeTrue()
        ->and(Hash::check('a-Strong-Password-1', $owner->password))->toBeTrue();
});

it('is safe to run again and does not create a second Super Admin', function () {
    $options = ['--name' => 'Platform Owner', '--email' => 'owner@lumix.example', '--password' => 'a-Strong-Password-1'];

    $this->artisan('lumix:install', $options)->assertSuccessful();
    $this->artisan('lumix:install', ['--email' => 'second@lumix.example', '--password' => 'another-Password-2'] + $options)->assertSuccessful();

    expect(User::count())->toBe(1);
});

it('refuses an invalid email or a weak password and creates nothing', function () {
    $this->artisan('lumix:install', ['--email' => 'not-an-email', '--password' => 'a-Strong-Password-1', '--no-interaction' => true])->assertFailed();
    $this->artisan('lumix:install', ['--email' => 'owner@lumix.example', '--password' => 'short', '--no-interaction' => true])->assertFailed();

    expect(User::count())->toBe(0);
});

it('will not run the destructive test-data seeders in production', function (string $seeder) {
    $school = School::factory()->create();
    app()->detectEnvironment(fn (): string => 'production');

    expect(fn () => app($seeder)->run())->toThrow(RuntimeException::class, 'production');

    expect(School::whereKey($school->id)->exists())->toBeTrue()
        ->and(User::where('email', 'admin@example.com')->exists())->toBeFalse();
})->with([DatabaseSeeder::class, LumixCollegeSeeder::class]);
