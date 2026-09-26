<?php

namespace App\Filament\Resources\Concerns\DrillDown;

use App\Models\Department;
use App\Models\Faculty;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/**
 * Step 2: the departments of one faculty.
 */
abstract class DepartmentStepPage extends DrillDownStepPage
{
    #[Locked]
    public int $facultyId;

    public function mount(int|string $faculty): void
    {
        // Resolved against what this user may see, so another school's faculty id is a 404.
        $this->facultyId = static::drillDownSource()->resolveFaculty($faculty)->getKey();
    }

    protected function faculty(): Faculty
    {
        return static::drillDownSource()->resolveFaculty($this->facultyId);
    }

    public function getTitle(): string|Htmlable
    {
        return $this->faculty()->name;
    }

    public function getBreadcrumbs(): array
    {
        return $this->contextBreadcrumbs($this->faculty());
    }

    protected function getContextLine(): ?string
    {
        return $this->contextLine($this->faculty()).' · Choose a department';
    }

    public function getCards(): Collection
    {
        $resource = static::getResource();

        return static::drillDownSource()->departments($this->facultyId)->map(fn (array $row): array => [
            'title' => $row['department']->name,
            'subtitle' => collect([
                $row['department']->code,
                Department::PROGRAMME_TYPES[$row['department']->programme_type] ?? null,
            ])->filter()->implode(' · '),
            'count' => $row['count'],
            'unit' => $resource::getDrillDownUnit(),
            'url' => $resource::getUrl('levels', ['department' => $row['department']->getKey()]),
            'badge' => $resource::getDrillDownBadge($row['attention']),
        ])->concat($resource::getDrillDownExtraCards('department', $this->facultyId));
    }

    public function getEmptyMessage(): string
    {
        return static::getResource()::getDrillDownEmptyMessage();
    }
}
