<?php

namespace App\Filament\Resources\Levels\Pages;

use App\Actions\ChangeLevelProgrammeType;
use App\Filament\Resources\Levels\LevelResource;
use App\Filament\Resources\Levels\Tables\LevelsTable;
use DomainException;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditLevel extends EditRecord
{
    protected static string $resource = LevelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(fn (DeleteAction $action) => LevelsTable::haltIfInUse($this->getRecord(), $action)),
        ];
    }

    /**
     * The programme type goes through ChangeLevelProgrammeType, which
     * records the change and refuses it for a level in use. It is missing
     * from $data when the field was locked.
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $programmeType = $data['programme_type'] ?? null;
        unset($data['programme_type']);

        $record->update($data);

        if ($programmeType === null) {
            return $record;
        }

        try {
            app(ChangeLevelProgrammeType::class)->handle($record, $programmeType, auth()->user());
        } catch (DomainException $exception) {
            Notification::make()->danger()->title('Programme type not changed')->body($exception->getMessage())->send();

            $this->halt(shouldRollbackDatabaseTransaction: true);
        }

        return $record;
    }
}
