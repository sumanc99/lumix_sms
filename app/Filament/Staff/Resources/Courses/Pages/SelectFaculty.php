<?php

namespace App\Filament\Staff\Resources\Courses\Pages;

use App\Filament\Resources\Concerns\DrillDown\FacultyStepPage;
use App\Filament\Staff\Resources\Courses\CourseResource;

class SelectFaculty extends FacultyStepPage
{
    protected static string $resource = CourseResource::class;
}
