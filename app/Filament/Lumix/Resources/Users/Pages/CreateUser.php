<?php

namespace App\Filament\Lumix\Resources\Users\Pages;

use App\Filament\Lumix\Resources\Users\UserResource;
use App\Models\UserRole;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // The Lumix panel is Super Admin only, and its sole purpose here is
        // to create school Admins - so every user created through it is
        // given the Admin role, with no picker exposed on the form.
        $data['role'] = UserRole::Admin;

        return $data;
    }
}
