<?php

use App\Filament\Lumix\Resources\Users\Pages\CreateUser;
use App\Filament\Lumix\Resources\Users\Pages\EditUser;
use App\Filament\Lumix\Resources\Users\Pages\ListUsers;
use App\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseHas;

beforeEach(function () {
    Filament::setCurrentPanel('lumix');

    $role = Role::create(['name' => 'Super Admin']);
    $superAdmin = User::factory()->create();
    $superAdmin->roles()->attach($role);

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
        ->assertFormFieldDoesNotExist('roles')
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

    expect($created->roles->pluck('name'))->toContain('Admin');
});

it('creates the Admin role on demand if it does not already exist', function () {
    expect(Role::where('name', 'Admin')->exists())->toBeFalse();

    $newUser = User::factory()->make();

    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => $newUser->name,
            'email' => $newUser->email,
            'password' => 'password',
        ])
        ->call('create')
        ->assertNotified();

    $created = User::where('email', $newUser->email)->firstOrFail();

    expect($created->roles->pluck('name'))->toContain('Admin');
});

it('does not touch existing role assignments when editing a user', function () {
    $adminRole = Role::create(['name' => 'Admin']);
    $hodRole = Role::create(['name' => 'HOD']);

    $user = User::factory()->create();
    $user->roles()->attach([$adminRole->id, $hodRole->id]);

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['name' => 'Renamed Staff Member'])
        ->call('save')
        ->assertNotified();

    expect($user->fresh()->roles->pluck('name')->sort()->values()->all())
        ->toBe(['Admin', 'HOD']);
});
