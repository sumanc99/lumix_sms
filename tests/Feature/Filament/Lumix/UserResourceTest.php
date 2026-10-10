<?php

use App\Filament\Lumix\Resources\Users\Pages\CreateUser;
use App\Filament\Lumix\Resources\Users\Pages\EditUser;
use App\Filament\Lumix\Resources\Users\Pages\ListUsers;
use App\Models\User;
use App\Models\UserRole;
use Filament\Facades\Filament;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseHas;

beforeEach(function () {
    Filament::setCurrentPanel('lumix');

    $superAdmin = User::factory()->create(['role' => UserRole::SuperAdmin]);

    test()->actingAs($superAdmin);
});

it('can load the list page', function () {
    Livewire::test(ListUsers::class)->assertOk();
});

it('can load the create page', function () {
    Livewire::test(CreateUser::class)->assertOk();
});

it('assigns the Admin role to a user created through the Lumix panel, with no role picker on the form', function () {
    $newUser = User::factory()->make();

    Livewire::test(CreateUser::class)
        ->assertFormFieldDoesNotExist('role')
        ->fillForm([
            'name' => $newUser->name,
            'email' => $newUser->email,
            'password' => 'password',
            'is_active' => true,
        ])
        ->call('create')
        ->assertNotified()
        ->assertRedirect();

    assertDatabaseHas(User::class, [
        'email' => $newUser->email,
    ]);

    $created = User::where('email', $newUser->email)->firstOrFail();

    expect($created->role)->toBe(UserRole::Admin);
});

it('does not change a user\'s role when editing them', function () {
    $user = User::factory()->create(['role' => UserRole::Admin]);

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['name' => 'Renamed Staff Member'])
        ->call('save')
        ->assertNotified();

    expect($user->fresh()->role)->toBe(UserRole::Admin);
});
