<?php

namespace App\Filament\Resources\ProgressionPaths\Pages;

use App\Filament\Resources\ProgressionPaths\ProgressionPathResource;
use App\Models\ProgressionPath;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditProgressionPath extends EditRecord
{
    protected static string $resource = ProgressionPathResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // the policy refuses a path departments still follow; show why instead of hiding it
            DeleteAction::make()
                ->authorizationTooltip(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var ProgressionPath $path */
        $path = $this->getRecord();
        $data['level_codes'] = $path->levelCodes();

        return $data;
    }

    /**
     * The programme type is missing from $data when the field was locked.
     *
     * @param  ProgressionPath  $record
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->update(array_intersect_key($data, array_flip(['name', 'programme_type'])));
        $record->setLevels(array_values($data['level_codes'] ?? []));

        return $record;
    }
}
