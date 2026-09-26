<?php

namespace App\Filament\Staff\Resources\CbtTests\Pages;

use App\Filament\Staff\Resources\CbtTests\CbtTestResource;
use App\Models\Department;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;

/**
 * Step 1: departments.
 */
class SelectDepartment extends CbtStepPage
{
    protected static ?string $title = 'CBT Tests';

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Choose a department';
    }

    public function getCards(): Collection
    {
        return $this->drillDown()->departments()->map(fn (array $row): array => [
            'title' => $row['department']?->name ?? 'Shared electives',
            'subtitle' => $row['department']
                ? Department::PROGRAMME_TYPES[$row['department']->programme_type] ?? null
                : 'Not owned by one department',
            'count' => $row['courses'],
            'unit' => 'Course',
            'url' => CbtTestResource::getUrl('levels', ['department' => $row['key']]),
            'badge' => $this->pendingBadge($row['pending']),
        ]);
    }
}
