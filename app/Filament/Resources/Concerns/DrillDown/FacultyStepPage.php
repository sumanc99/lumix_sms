<?php

namespace App\Filament\Resources\Concerns\DrillDown;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;

/**
 * Step 1: faculties. Users who work in a single department (an HOD) skip
 * straight to that department's levels.
 */
abstract class FacultyStepPage extends DrillDownStepPage
{
    public function mount(): void
    {
        $departmentId = static::drillDownSource()->fixedDepartmentId();

        if ($departmentId !== null) {
            $this->redirect(static::getResource()::getUrl('levels', ['department' => $departmentId]));
        }
    }

    public function getTitle(): string|Htmlable
    {
        return static::getResource()::getNavigationLabel();
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    protected function getContextLine(): ?string
    {
        return 'Choose a faculty';
    }

    public function getCards(): Collection
    {
        $resource = static::getResource();

        return static::drillDownSource()->faculties()->map(fn (array $row): array => [
            'title' => $row['faculty']->name,
            'subtitle' => null,
            'count' => $row['count'],
            'unit' => $resource::getDrillDownUnit(),
            'url' => $resource::getUrl('departments', ['faculty' => $row['faculty']->getKey()]),
            'badge' => $resource::getDrillDownBadge($row['attention']),
        ])->concat($resource::getDrillDownExtraCards('faculty'));
    }

    public function getEmptyMessage(): string
    {
        return static::getResource()::getDrillDownEmptyMessage();
    }
}
