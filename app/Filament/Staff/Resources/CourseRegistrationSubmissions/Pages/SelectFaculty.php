<?php

namespace App\Filament\Staff\Resources\CourseRegistrationSubmissions\Pages;

use App\Filament\Resources\Concerns\DrillDown\FacultyStepPage;
use App\Filament\Staff\Resources\CourseRegistrationSubmissions\CourseRegistrationSubmissionResource;

class SelectFaculty extends FacultyStepPage
{
    protected static string $resource = CourseRegistrationSubmissionResource::class;
}
