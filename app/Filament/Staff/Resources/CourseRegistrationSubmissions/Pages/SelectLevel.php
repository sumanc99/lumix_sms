<?php

namespace App\Filament\Staff\Resources\CourseRegistrationSubmissions\Pages;

use App\Filament\Resources\Concerns\DrillDown\LevelStepPage;
use App\Filament\Staff\Resources\CourseRegistrationSubmissions\CourseRegistrationSubmissionResource;

class SelectLevel extends LevelStepPage
{
    protected static string $resource = CourseRegistrationSubmissionResource::class;
}
