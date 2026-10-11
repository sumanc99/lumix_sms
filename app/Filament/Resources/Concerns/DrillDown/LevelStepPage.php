<?php

namespace App\Filament\Resources\Concerns\DrillDown;

use App\Models\Department;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/**
 * Step 3: the levels of one department.
 */
abstract class LevelStepPage extends DrillDownStepPage
{
    #[Locked]
    public int $departmentId;

    public function mount(int|string $department): void
    {
        // Resolved against what this user may see, so another school's or department's id is a 404.
        $this->departmentId = static::drillDownSource()->resolveDepartment($department)->getKey();
    }

    protected function department(): Department
    {
        return static::drillDownSource()->resolveDepartment($this->departmentId);
    }

    public function getTitle(): string|Htmlable
    {
        return $this->department()->labelWithProgramme();
    }

    public function getBreadcrumbs(): array
    {
        return $this->contextBreadcrumbs($this->department()->faculty, $this->department());
    }

    protected function getContextLine(): ?string
    {
        $department = $this->department();

        return $this->contextLine($department->faculty, $department).' · Choose a level';
    }

    public function getCards(): Collection
    {
        $resource = static::getResource();

        return static::drillDownSource()->levels($this->departmentId)->map(fn (array $row): array => [
            'title' => $row['label'],
            'subtitle' => null,
            'count' => $row['count'],
            'unit' => $resource::getDrillDownUnit(),
            'url' => $resource::getListUrl($this->departmentId, $row['code']),
            'badge' => $resource::getDrillDownBadge($row['attention']),
        ])->concat($resource::getDrillDownExtraCards('level', null, $this->departmentId));
    }

    public function getEmptyMessage(): string
    {
        return static::getResource()::getDrillDownEmptyMessage();
    }
}
