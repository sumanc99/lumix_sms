<?php

namespace App\Filament\Resources\Levels\Pages;

use App\Filament\Resources\Levels\LevelResource;
use Filament\Resources\Pages\CreateRecord;

class CreateLevel extends CreateRecord
{
    protected static string $resource = LevelResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Not a form field - always the creating Admin's own school, never
        // client-controlled.
        $data['school_id'] = auth()->user()->school_id;

        return $data;
    }
}
