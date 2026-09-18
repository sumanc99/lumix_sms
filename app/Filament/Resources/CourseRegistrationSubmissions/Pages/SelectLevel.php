<?php

namespace App\Filament\Resources\CourseRegistrationSubmissions\Pages;

use App\Filament\Resources\Concerns\DrillDown\LevelStepPage;
use App\Filament\Resources\CourseRegistrationSubmissions\CourseRegistrationSubmissionResource;

class SelectLevel extends LevelStepPage
{
    protected static string $resource = CourseRegistrationSubmissionResource::class;
}
