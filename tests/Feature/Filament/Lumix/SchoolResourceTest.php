<?php

use App\Filament\Lumix\Resources\Schools\Pages\CreateSchool;
use App\Filament\Lumix\Resources\Schools\Pages\EditSchool;
use App\Filament\Lumix\Resources\Schools\Pages\ListSchools;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseHas;

beforeEach(function () {
    Filament::setCurrentPanel('lumix');

    $role = Role::create(['name' => 'Super Admin']);
    $user = User::factory()->create();
    $user->roles()->attach($role);

    test()->actingAs($user);
});

it('can load the list page and see schools', function () {
    $schools = School::factory()->count(3)->create();

    Livewire::test(ListSchools::class)
        ->assertOk()
        ->assertCanSeeTableRecords($schools);
});

it('can load the create page', function () {
    Livewire::test(CreateSchool::class)->assertOk();
});

it('can create a school', function () {
    Livewire::test(CreateSchool::class)
        ->fillForm([
            'name' => 'Example University',
            'slug' => 'example-university',
            'email' => 'contact@example-university.test',
            'is_active' => true,
        ])
        ->call('create')
        ->assertNotified()
        ->assertRedirect();

    assertDatabaseHas(School::class, [
        'name' => 'Example University',
        'slug' => 'example-university',
        'email' => 'contact@example-university.test',
        'is_active' => true,
    ]);
});

it('defaults is_active to true when creating a school', function () {
    Livewire::test(CreateSchool::class)
        ->fillForm([
            'name' => 'Default Active School',
            'slug' => 'default-active-school',
        ])
        ->call('create')
        ->assertNotified();

    assertDatabaseHas(School::class, [
        'name' => 'Default Active School',
        'is_active' => true,
    ]);
});

it('validates the create form', function (array $data, array $errors) {
    Livewire::test(CreateSchool::class)
        ->fillForm([
            'name' => 'Some School',
            'slug' => 'some-school',
            ...$data,
        ])
        ->call('create')
        ->assertHasFormErrors($errors)
        ->assertNotNotified()
        ->assertNoRedirect();
})->with([
    '`name` is required' => [['name' => null], ['name' => 'required']],
    '`slug` is required' => [['slug' => null], ['slug' => 'required']],
    '`email` must be a valid email address' => [['email' => 'not-an-email'], ['email' => 'email']],
]);

it('rejects a duplicate slug', function () {
    School::factory()->create(['slug' => 'taken-slug']);

    Livewire::test(CreateSchool::class)
        ->fillForm([
            'name' => 'Another School',
            'slug' => 'taken-slug',
        ])
        ->call('create')
        ->assertHasFormErrors(['slug' => 'unique'])
        ->assertNotNotified();
});

it('rejects a duplicate email', function () {
    School::factory()->create(['email' => 'taken@example.test']);

    Livewire::test(CreateSchool::class)
        ->fillForm([
            'name' => 'Another School',
            'slug' => 'another-school',
            'email' => 'taken@example.test',
        ])
        ->call('create')
        ->assertHasFormErrors(['email' => 'unique'])
        ->assertNotNotified();
});

it('can load the edit page with existing values', function () {
    $school = School::factory()->create();

    Livewire::test(EditSchool::class, ['record' => $school->getRouteKey()])
        ->assertOk()
        ->assertSchemaStateSet([
            'name' => $school->name,
            'slug' => $school->slug,
            'email' => $school->email,
        ]);
});

it('can update a school', function () {
    $school = School::factory()->create();

    Livewire::test(EditSchool::class, ['record' => $school->getRouteKey()])
        ->fillForm(['name' => 'Renamed School'])
        ->call('save')
        ->assertNotified();

    assertDatabaseHas(School::class, [
        'id' => $school->id,
        'name' => 'Renamed School',
    ]);
});

it('does not flag the current record\'s own slug or email as a duplicate when updating', function () {
    $school = School::factory()->create(['slug' => 'unchanged-slug', 'email' => 'unchanged@example.test']);

    Livewire::test(EditSchool::class, ['record' => $school->getRouteKey()])
        ->fillForm(['name' => 'Still Unique'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();
});
