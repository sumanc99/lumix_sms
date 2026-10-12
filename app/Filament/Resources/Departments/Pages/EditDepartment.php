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

    /**
     * Filament nulls $this->record right after a successful delete, before
     * successRedirectUrl is evaluated, so the destination has to be captured
     * earlier - in ->before(), while the record still exists. It's stored
     * here rather than in a local variable closed over by both callbacks,
     * because getHeaderActions() is rebuilt more than once per request, so
     * the two closures can end up on different Action instances; a property
     * on $this is shared by all of them.
     */
    protected ?string $deleteRedirectUrl = null;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (): void {
                    $this->deleteRedirectUrl = $this->listUrl();
                })
                ->successRedirectUrl(fn (): string => $this->deleteRedirectUrl),
        ];
    }

    protected function listUrl(): string
    {
        return DepartmentResource::getListUrl($this->getRecord()->faculty_id);
    }
}
