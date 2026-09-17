<?php

namespace App\Filament\Resources\Students\Pages;

use App\Filament\Resources\Students\StudentResource;
use Filament\Resources\Pages\CreateRecord;

class CreateStudent extends CreateRecord
{
    protected static string $resource = StudentResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Not a form field - always the creating Admin's own school, never
        // client-controlled.
        $data['school_id'] = auth()->user()->school_id;

        return $data;
    }
}
