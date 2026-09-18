<?php

namespace App\Filament\Resources\Students\Pages;

use App\Filament\Resources\Students\StudentResource;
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
        return [
            DeleteAction::make()
                ->successRedirectUrl(fn (): string => $this->listUrl()),
        ];
    }

    protected function listUrl(): string
    {
        return StudentResource::getListUrl($this->getRecord()->department_id, $this->getRecord()->level ?: null);
    }
}
