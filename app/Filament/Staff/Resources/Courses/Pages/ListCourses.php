<?php

namespace App\Filament\Staff\Resources\Courses\Pages;

use App\Filament\Staff\Resources\Courses\CourseResource;
use Filament\Resources\Pages\ListRecords;

class ListCourses extends ListRecords
{
    protected static string $resource = CourseResource::class;
}
