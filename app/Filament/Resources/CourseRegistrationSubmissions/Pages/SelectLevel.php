<?php

namespace App\Filament\Resources\CourseRegistrationSubmissions\Pages;

use App\Filament\Resources\Concerns\DrillDown\LevelStepPage;
use App\Filament\Resources\Concerns\HasBulkApproveActions;
use App\Filament\Resources\CourseRegistrationSubmissions\CourseRegistrationSubmissionResource;

class SelectLevel extends LevelStepPage
{
    use HasBulkApproveActions;

    protected static string $resource = CourseRegistrationSubmissionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...parent::getHeaderActions(),
            $this->bulkApproveDepartmentAction(),
        ];
    }
}
