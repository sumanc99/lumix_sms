<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Resources\Concerns\DrillDown\DepartmentStepPage;
use App\Filament\Resources\Courses\CourseResource;

class SelectDepartment extends DepartmentStepPage
{
    protected static string $resource = CourseResource::class;
}
