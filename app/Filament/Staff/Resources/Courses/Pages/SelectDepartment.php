<?php

namespace App\Filament\Staff\Resources\Courses\Pages;

use App\Filament\Resources\Concerns\DrillDown\DepartmentStepPage;
use App\Filament\Staff\Resources\Courses\CourseResource;

class SelectDepartment extends DepartmentStepPage
{
    protected static string $resource = CourseResource::class;
}
