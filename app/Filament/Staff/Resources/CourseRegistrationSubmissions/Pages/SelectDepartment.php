<?php

namespace App\Filament\Staff\Resources\CourseRegistrationSubmissions\Pages;

use App\Filament\Resources\Concerns\DrillDown\DepartmentStepPage;
use App\Filament\Resources\Concerns\HasBulkApproveActions;
use App\Filament\Staff\Resources\CourseRegistrationSubmissions\CourseRegistrationSubmissionResource;

class SelectDepartment extends DepartmentStepPage
{
    use HasBulkApproveActions;

    protected static string $resource = CourseRegistrationSubmissionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...parent::getHeaderActions(),
            $this->bulkApproveFacultyAction(),
        ];
    }
}
