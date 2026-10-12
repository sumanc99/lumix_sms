<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Resources\Concerns\HandlesCourseScope;
use App\Filament\Resources\Courses\CourseResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCourse extends EditRecord
{
    use HandlesCourseScope;

    protected static string $resource = CourseResource::class;

    protected function getHeaderActions(): array
    {
        $listUrl = null;

        return [
            DeleteAction::make()
                ->hidden(fn (): bool => $this->getRecord()->registrations()->exists())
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
        return CourseResource::getCourseListUrl($this->getRecord());
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return $this->fillScope($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->extractScope($data);
    }

    protected function afterSave(): void
    {
        $this->syncEligibleDepartments();
    }
}
