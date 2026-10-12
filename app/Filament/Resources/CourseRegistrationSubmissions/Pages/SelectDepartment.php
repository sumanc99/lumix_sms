<?php

namespace App\Filament\Resources\CourseRegistrationSubmissions\Pages;

use App\Filament\Resources\Concerns\DrillDown\DepartmentStepPage;
use App\Filament\Resources\CourseRegistrationSubmissions\CourseRegistrationSubmissionResource;

class SelectDepartment extends DepartmentStepPage
{
    protected static string $resource = CourseRegistrationSubmissionResource::class;
}
