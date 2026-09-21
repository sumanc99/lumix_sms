<?php

use App\Models\Role;
use App\Models\School;
use App\Models\User;

it('shows the Lumix landing page to a visitor, without any school\'s identity', function () {
    School::factory()->create(['name' => 'Northfield Polytechnic', 'logo_path' => 'school-logos/northfield.png']);

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('welcome')->where('name', 'Lumix SMS'))
        ->assertDontSee('Laravel')
        ->assertDontSee('Northfield Polytechnic');
});

it('shows the same page whichever school exists, and needs none', function () {
    $this->get('/')->assertOk();

    School::factory()->count(3)->create();

    $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->component('welcome')->has('name'));
});

it('is served on the existing home route, alongside the shared login', function () {
    expect(route('home', absolute: false))->toBe('/')
        ->and(route('login', absolute: false))->toBe('/login');
});

it('offers a signed-in staff member their workspace instead of the login', function () {
    $user = User::factory()->staff()->create();
    $user->roles()->attach(Role::firstOrCreate(['name' => 'Lecturer']));

    $this->actingAs($user)->get('/')->assertOk()->assertInertia(fn ($page) => $page->where('auth.user.id', $user->id));
});
