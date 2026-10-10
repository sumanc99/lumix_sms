<?php

namespace App\Filament\Staff\Resources\Students\Pages;

use App\Filament\Staff\Resources\Students\StudentResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStudent extends CreateRecord
{
    protected static string $resource = StudentResource::class;

    protected function getRedirectUrl(): string
    {
        return StudentResource::getListUrl($this->getRecord()->department_id, $this->getRecord()->level);
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Not a form field - always the acting staff member's own school,
        // never client-controlled.
        $data['school_id'] = auth()->user()->school_id;

        return $data;
    }
}
