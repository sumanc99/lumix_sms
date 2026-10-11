<?php

namespace App\Filament\Resources\Faculties\Pages;

use App\Filament\Resources\Faculties\FacultyResource;
use Filament\Resources\Pages\CreateRecord;

class CreateFaculty extends CreateRecord
{
    protected static string $resource = FacultyResource::class;

    protected function getRedirectUrl(): string
    {
        return FacultyResource::getListUrl($this->getRecord()->programme_type);
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Not a form field - always the creating Admin's own school, never
        // client-controlled.
        $data['school_id'] = auth()->user()->school_id;

        return $data;
    }
}
