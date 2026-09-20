<?php

namespace App\Filament\Staff\Resources\Courses\Pages;

use App\Filament\Staff\Resources\Courses\CourseResource;
use App\Filament\Staff\Resources\Courses\CourseSheetActions;
use Filament\Resources\Pages\ViewRecord;

class ViewCourse extends ViewRecord
{
    protected static string $resource = CourseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CourseSheetActions::group(fn () => $this->getRecord()),
        ];
    }
}
