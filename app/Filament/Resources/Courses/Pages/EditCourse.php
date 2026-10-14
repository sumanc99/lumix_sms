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
            // TEMPORARY: normally hidden once the course has any registrations,
            // since deleting it cascades through them (and any CBTs/results) too -
            // re-add `->hidden(fn (): bool => $this->getRecord()->registrations()->exists())`
            // once the one-off cleanup this was enabled for is done.
            DeleteAction::make()
                ->before(function (): void {
                    $this->deleteRedirectUrl = $this->listUrl();
                })
                ->successRedirectUrl(fn (): string => $this->deleteRedirectUrl),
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
