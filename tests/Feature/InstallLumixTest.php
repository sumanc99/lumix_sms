<?php

use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\LumixCollegeSeeder;

it('sets up the roles, their permissions and the Super Admin', function () {
    $this->artisan('lumix:install', ['--name' => 'Platform Owner', '--email' => 'owner@lumix.example', '--password' => 'a-Strong-Password-1'])
        ->assertSuccessful();

    expect(Role::pluck('name')->sort()->values()->all())->toBe(['Admin', 'Exam Officer', 'HOD', 'Lecturer', 'Student', 'Super Admin']);

    $owner = User::where('email', 'owner@lumix.example')->firstOrFail();

    expect($owner->isSuperAdmin())->toBeTrue()
        ->and($owner->school_id)->toBeNull()
        ->and($owner->is_active)->toBeTrue()
        ->and(Hash::check('a-Strong-Password-1', $owner->password))->toBeTrue()
        ->and($owner->hasPermissionTo('manage_schools'))->toBeTrue()
        ->and(Role::where('name', 'Exam Officer')->firstOrFail()->permissions()->pluck('name')->sort()->values()->all())->toBe(['manage_students', 'view_courses']);
});

it('is safe to run again and does not create a second Super Admin', function () {
    $options = ['--name' => 'Platform Owner', '--email' => 'owner@lumix.example', '--password' => 'a-Strong-Password-1'];

    $this->artisan('lumix:install', $options)->assertSuccessful();
    $this->artisan('lumix:install', ['--email' => 'second@lumix.example', '--password' => 'another-Password-2'] + $options)->assertSuccessful();

    expect(User::count())->toBe(1)->and(Role::count())->toBe(6);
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
