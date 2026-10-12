<?php

namespace App\Filament\Staff\Resources\Students\Pages;

use App\Filament\Staff\Resources\Students\StudentResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStudent extends EditRecord
{
    protected static string $resource = StudentResource::class;

    protected function getRedirectUrl(): ?string
    {
        return $this->listUrl();
    }

    protected function getHeaderActions(): array
    {
        $listUrl = null;

        return [
            DeleteAction::make()
                // the record is gone (and Filament nulls $this->record) by the
                // time successRedirectUrl is evaluated, so the URL must be
                // captured beforehand, while the record still exists
                ->before(function () use (&$listUrl): void {
                    $listUrl = $this->listUrl();
                })
                ->successRedirectUrl(fn (): string => $listUrl),
        ];
    }

    protected function listUrl(): string
    {
        return StudentResource::getListUrl($this->getRecord()->department_id, $this->getRecord()->level);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Not a form field - always the acting staff member's own school,
        // never client-controlled.
        $data['school_id'] = auth()->user()->school_id;

        return $data;
    }
}
