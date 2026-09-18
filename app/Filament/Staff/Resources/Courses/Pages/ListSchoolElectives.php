<?php

namespace App\Filament\Staff\Resources\Courses\Pages;

use App\Filament\Resources\Concerns\DrillDown\IsSharedElectiveList;
use App\Filament\Staff\Resources\Courses\CourseResource;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Electives open across the whole school (not owned by any faculty or department).
 */
class ListSchoolElectives extends ListRecords
{
    use IsSharedElectiveList;

    protected static string $resource = CourseResource::class;

    protected function getTableQuery(): Builder
    {
        return parent::getTableQuery()->schoolElectives();
    }

    public function getTitle(): string|Htmlable
    {
        return 'School-wide electives';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Open across the whole school';
    }

    public function getBreadcrumbs(): array
    {
        return $this->electiveBreadcrumbs(null, 'School-wide electives');
    }
}
