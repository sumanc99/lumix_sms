<?php

namespace App\Filament\Staff\Resources\Courses\Pages;

use App\Filament\Resources\Concerns\DrillDown\LevelStepPage;
use App\Filament\Staff\Resources\Courses\CourseResource;

class SelectLevel extends LevelStepPage
{
    protected static string $resource = CourseResource::class;
}
