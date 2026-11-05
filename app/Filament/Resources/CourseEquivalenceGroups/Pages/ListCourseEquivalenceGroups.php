<?php

namespace App\Filament\Resources\CourseEquivalenceGroups\Pages;

use App\Filament\Resources\CourseEquivalenceGroups\CourseEquivalenceGroupResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCourseEquivalenceGroups extends ListRecords
{
    protected static string $resource = CourseEquivalenceGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New group'),
        ];
    }
}
