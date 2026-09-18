<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Resources\Concerns\HandlesCourseLecturers;
use App\Filament\Resources\Concerns\HandlesCourseScope;
use App\Filament\Resources\Courses\CourseResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCourse extends CreateRecord
{
    use HandlesCourseLecturers;
    use HandlesCourseScope;

    protected static string $resource = CourseResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Not a form field - always the creating Admin's own school, never
        // client-controlled.
        $data['school_id'] = auth()->user()->school_id;

        return $this->extractLecturers($this->extractScope($data));
    }

    protected function getRedirectUrl(): string
    {
        return CourseResource::getCourseListUrl($this->getRecord());
    }

    protected function afterCreate(): void
    {
        $this->syncEligibleDepartments();
        $this->syncLecturers();
    }
}
