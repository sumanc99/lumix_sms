<?php

namespace App\Filament\Staff\Resources\CourseRegistrationSubmissions\Pages;

use App\Filament\Resources\Concerns\DrillDown\IsDrillDownLeaf;
use App\Filament\Staff\Resources\CourseRegistrationSubmissions\CourseRegistrationSubmissionResource;
use Filament\Resources\Pages\ListRecords;

/**
 * Students step of Faculty -> Department -> Level -> Students -> Course registration.
 */
class ListCourseRegistrationSubmissions extends ListRecords
{
    use IsDrillDownLeaf;

    protected static string $resource = CourseRegistrationSubmissionResource::class;
}
