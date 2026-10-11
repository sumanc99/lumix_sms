<?php

namespace App\Filament\Resources\Departments\Pages;

use App\Filament\Resources\Departments\DepartmentResource;
use App\Models\Faculty;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditDepartment extends EditRecord
{
    protected static string $resource = DepartmentResource::class;

    protected function getRedirectUrl(): ?string
    {
        return $this->listUrl();
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // Not picked directly - a department teaches whichever programme its
        // faculty is for, so re-derive it in case the faculty changed.
        $data['programme_type'] = Faculty::find($data['faculty_id'])?->programme_type;

        return $data;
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
        return DepartmentResource::getListUrl($this->getRecord()->faculty_id);
    }
}
