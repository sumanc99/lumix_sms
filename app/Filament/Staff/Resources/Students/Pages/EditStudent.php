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
        return [
            DeleteAction::make()
                ->successRedirectUrl(fn (): string => $this->listUrl()),
        ];
    }

    protected function listUrl(): string
    {
        return StudentResource::getListUrl($this->getRecord()->department_id, $this->getRecord()->level);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $user = auth()->user();

        // Not form fields - always the acting staff member's own school
        // (and, for an HOD, their own department), never client-controlled.
        $data['school_id'] = $user->school_id;

        if ($user->isHod()) {
            $data['department_id'] = $user->department_id;
        }

        return $data;
    }
}
