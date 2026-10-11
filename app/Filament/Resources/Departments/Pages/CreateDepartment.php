<?php

namespace App\Filament\Resources\Departments\Pages;

use App\Filament\Resources\Departments\DepartmentResource;
use App\Models\Faculty;
use Filament\Resources\Pages\CreateRecord;

class CreateDepartment extends CreateRecord
{
    protected static string $resource = DepartmentResource::class;

    protected function getRedirectUrl(): string
    {
        return DepartmentResource::getListUrl($this->getRecord()->faculty_id);
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Not a form field - always the creating Admin's own school, never
        // client-controlled.
        $data['school_id'] = auth()->user()->school_id;

        // Not picked directly - a department teaches whichever programme its
        // faculty is for.
        $data['programme_type'] = Faculty::find($data['faculty_id'])?->programme_type;

        return $data;
    }
}
