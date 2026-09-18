<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Resources\Concerns\HandlesCourseLecturers;
use App\Filament\Resources\Concerns\HandlesCourseScope;
use App\Filament\Resources\Courses\CourseResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCourse extends EditRecord
{
    use HandlesCourseLecturers;
    use HandlesCourseScope;

    protected static string $resource = CourseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->hidden(fn (): bool => $this->getRecord()->registrations()->exists())
                ->successRedirectUrl(fn (): string => $this->listUrl()),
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
        $data['lecturers'] = $this->getRecord()->lecturers()->pluck('users.id')->all();

        return $this->fillScope($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->extractLecturers($this->extractScope($data));
    }

    protected function afterSave(): void
    {
        $this->syncEligibleDepartments();
        $this->syncLecturers();
    }
}
