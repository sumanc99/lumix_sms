<?php

namespace App\Filament\Resources\AcademicSessions\Pages;

use App\Filament\Resources\AcademicSessions\AcademicSessionResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAcademicSession extends CreateRecord
{
    protected static string $resource = AcademicSessionResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Not a form field - always the creating Admin's own school, never
        // client-controlled.
        $data['school_id'] = auth()->user()->school_id;

        return $data;
    }
}
