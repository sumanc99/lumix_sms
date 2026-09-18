<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Resources\Concerns\DrillDown\LevelStepPage;
use App\Filament\Resources\Courses\CourseResource;

class SelectLevel extends LevelStepPage
{
    protected static string $resource = CourseResource::class;
}
