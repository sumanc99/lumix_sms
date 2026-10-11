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
        return [
            DeleteAction::make()
                ->successRedirectUrl(fn (): string => $this->listUrl()),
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
