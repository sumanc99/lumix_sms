<?php

namespace App\Filament\Resources\GradingSchemes\Pages;

use App\Actions\Results\SaveGradingScheme;
use App\Filament\Resources\GradingSchemes\GradingSchemeResource;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class CreateGradingScheme extends CreateRecord
{
    protected static string $resource = GradingSchemeResource::class;

    /**
     * Saved through SaveGradingScheme, which checks the whole scheme and
     * records the confirmation.
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(SaveGradingScheme::class)->handle(auth()->user()->school_id, null, $data, (bool) ($data['values_confirmed'] ?? false), auth()->user());
        } catch (InvalidArgumentException|DomainException $exception) {
            Notification::make()->danger()->title('The scheme was not saved')->body($exception->getMessage())->persistent()->send();

            throw (new Halt)->rollBackDatabaseTransaction();
        }
    }

    protected function getRedirectUrl(): string
    {
        return GradingSchemeResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
