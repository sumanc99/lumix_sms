<?php

use App\Models\Role;
use App\Models\School;
use App\Models\User;

it('renders light unless the user chose dark, ignoring an old "system" choice', function (?string $cookie, bool $dark) {
    $request = $cookie === null ? $this : $this->withUnencryptedCookie('appearance', $cookie);
    $html = $request->get('/')->assertOk()->getContent();

    expect(str_contains($html, '<html lang="en" class="dark"'))->toBe($dark);
})->with([
    'no choice yet' => [null, false],
    'light' => ['light', false],
    'an old system choice' => ['system', false],
    'dark' => ['dark', true],
]);

it('treats a stored "system" theme as light in the panels and hides the follow-the-system button', function () {
    $school = School::factory()->create();
    $admin = User::factory()->staff()->create(['school_id' => $school->id]);
    $admin->roles()->attach(Role::firstOrCreate(['name' => 'Admin']));

    $html = $this->actingAs($admin)->get('/admin')->assertOk()->getContent();

    expect($html)->toContain("localStorage.getItem('theme')==='system'")
        ->and($html)->toContain('.fi-theme-switcher-btn[aria-label="Enable system theme"]');
});
