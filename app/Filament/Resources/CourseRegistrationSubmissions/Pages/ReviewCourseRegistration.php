<?php

namespace App\Filament\Resources\CourseRegistrationSubmissions\Pages;

use App\Filament\Resources\Concerns\ReviewsCourseRegistration;
use App\Filament\Resources\CourseRegistrationSubmissions\CourseRegistrationSubmissionResource;
use Filament\Resources\Pages\Page;

class ReviewCourseRegistration extends Page
{
    use ReviewsCourseRegistration;

    protected static string $resource = CourseRegistrationSubmissionResource::class;
}
