<?php

namespace App\Filament\Resources\Faculties\Pages;

use App\Filament\Resources\Faculties\FacultyResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditFaculty extends EditRecord
{
    protected static string $resource = FacultyResource::class;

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

    protected function getRedirectUrl(): ?string
    {
        return $this->listUrl();
    }

    protected function listUrl(): string
    {
        return FacultyResource::getListUrl($this->getRecord()->programme_type);
    }
}
