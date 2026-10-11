<?php

namespace App\Filament\Resources\Concerns\DrillDown;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;

/**
 * Last step: the records of one department and level, shown as a table.
 * For a ListRecords page. The department and level are locked and checked
 * against what this user may see, and the resource query is narrowed further.
 */
trait IsDrillDownLeaf
{
    use HasDrillDownContext;

    #[Locked]
    public int $departmentId;

    #[Locked]
    public string $levelCode;

    public function mount(int|string $department = 0, string $level = DrillDownSource::NO_LEVEL): void
    {
        $this->departmentId = static::drillDownSource()->resolveDepartment($department)->getKey();
        $this->levelCode = $level;

        parent::mount();
    }

    protected function getTableQuery(): Builder
    {
        return static::drillDownSource()->narrow(parent::getTableQuery(), $this->departmentId, $this->levelCode);
    }

    public function getTitle(): string|Htmlable
    {
        return static::drillDownSource()->resolveDepartment($this->departmentId)->labelWithProgramme().' — '.static::drillDownSource()->levelName($this->levelCode);
    }

    public function getSubheading(): string|Htmlable|null
    {
        $department = static::drillDownSource()->resolveDepartment($this->departmentId);

        return $this->contextLine($department->faculty, $department, static::drillDownSource()->levelName($this->levelCode));
    }

    public function getBreadcrumbs(): array
    {
        $department = static::drillDownSource()->resolveDepartment($this->departmentId);

        return $this->contextBreadcrumbs($department->faculty, $department, static::drillDownSource()->levelName($this->levelCode));
    }
}
