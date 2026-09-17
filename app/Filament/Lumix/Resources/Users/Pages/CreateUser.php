<?php

namespace App\Filament\Lumix\Resources\Users\Pages;

use App\Filament\Lumix\Resources\Users\UserResource;
use App\Models\Role;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function afterCreate(): void
    {
        // The Lumix panel is Super Admin only, and its sole purpose here is
        // to create school Admins - so every user created through it is
        // given the Admin role, with no picker exposed on the form.
        $adminRole = Role::query()->firstOrCreate(['name' => 'Admin']);

        $this->record->roles()->syncWithoutDetaching([$adminRole->id]);
    }
}
