<?php

namespace App\Filament\Staff\Resources\Courses\Pages;

use App\Filament\Resources\Concerns\DrillDown\IsDrillDownLeaf;
use App\Filament\Staff\Resources\Courses\CourseResource;
use Filament\Resources\Pages\ListRecords;

/**
 * Last step of Faculty -> Department -> Level -> Courses.
 */
class ListCourses extends ListRecords
{
    use IsDrillDownLeaf;

    protected static string $resource = CourseResource::class;
}
