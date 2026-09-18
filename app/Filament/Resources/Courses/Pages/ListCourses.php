<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Resources\Concerns\DrillDown\IsDrillDownLeaf;
use App\Filament\Resources\Courses\CourseResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

/**
 * Last step of Faculty -> Department -> Level -> Courses.
 */
class ListCourses extends ListRecords
{
    use IsDrillDownLeaf;

    protected static string $resource = CourseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
