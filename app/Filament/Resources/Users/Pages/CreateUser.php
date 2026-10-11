<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\UserRole;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function getRedirectUrl(): string
    {
        return UserResource::getListUrl();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Not form fields - always the creating Admin's own school, and the
        // only staff role there is, with no picker exposed on the form.
        $data['school_id'] = auth()->user()->school_id;
        $data['role'] = UserRole::ExamOfficer;

        return $data;
    }
}
