<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;

test('a user cannot change their own password: an administrator does that', function () {
    $user = User::factory()->create();

    expect(Route::has('security.edit'))->toBeFalse()
        ->and(Route::has('user-password.update'))->toBeFalse();

    $this->actingAs($user)->get('/settings/security')->assertNotFound();
    $this->actingAs($user)
        ->put('/settings/password', ['current_password' => 'password', 'password' => 'a-new-Password-1', 'password_confirmation' => 'a-new-Password-1'])
        ->assertNotFound();

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

test('the settings screens that remain are profile and appearance', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('profile.edit'))->assertOk();
    $this->actingAs($user)->get(route('appearance.edit'))->assertOk();
});
