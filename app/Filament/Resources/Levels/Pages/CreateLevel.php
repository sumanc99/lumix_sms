<?php

namespace App\Filament\Resources\Levels\Pages;

use App\Actions\ChangeLevelProgrammeType;
use App\Filament\Resources\Levels\LevelResource;
use App\Models\Level;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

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

    /**
     * The programme type goes through ChangeLevelProgrammeType so the
     * choice is recorded with who made it.
     */
    protected function handleRecordCreation(array $data): Model
    {
        $programmeType = $data['programme_type'];
        unset($data['programme_type']);

        $level = Level::create($data);

        app(ChangeLevelProgrammeType::class)->handle($level, $programmeType, auth()->user());

        return $level;
    }
}
