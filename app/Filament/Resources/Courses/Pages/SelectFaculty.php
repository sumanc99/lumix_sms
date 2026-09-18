<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Resources\Concerns\DrillDown\FacultyStepPage;
use App\Filament\Resources\Courses\CourseResource;

class SelectFaculty extends FacultyStepPage
{
    protected static string $resource = CourseResource::class;
}
