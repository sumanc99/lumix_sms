<?php

namespace App\Filament\Resources\ProgressionPaths\Pages;

use App\Filament\Resources\ProgressionPaths\ProgressionPathResource;
use App\Models\ProgressionPath;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateProgressionPath extends CreateRecord
{
    protected static string $resource = ProgressionPathResource::class;

    /**
     * The levels are not a relationship field: setLevels() checks them and
     * numbers them, with the last one final.
     */
    protected function handleRecordCreation(array $data): Model
    {
        $path = ProgressionPath::create([
            'school_id' => auth()->user()->school_id,
            'name' => $data['name'],
            'programme_type' => $data['programme_type'],
        ]);

        $path->setLevels(array_values($data['level_codes'] ?? []));

        return $path;
    }
}
