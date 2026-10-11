<?php

namespace App\Filament\Staff\Resources\CbtTests\Pages;

use App\Filament\Staff\Resources\CbtTests\CbtTestResource;
use App\Models\Department;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/**
 * Step 2: the levels of one department (or of the shared electives).
 */
class SelectLevel extends CbtStepPage
{
    #[Locked]
    public string $departmentKey;

    public function mount(string $department): void
    {
        // resolved against the courses this user may reach, so anything else is a 404
        $this->drillDown()->resolveDepartment($department);
        $this->departmentKey = $department;
    }

    protected function department(): ?Department
    {
        return $this->drillDown()->resolveDepartment($this->departmentKey);
    }

    public function getTitle(): string|Htmlable
    {
        return $this->department()?->labelWithProgramme() ?? 'Shared electives';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Department: '.($this->department()?->labelWithProgramme() ?? 'Shared electives').' · Choose a level';
    }

    public function getBreadcrumbs(): array
    {
        return $this->crumbs([[$this->department()?->labelWithProgramme() ?? 'Shared electives', null]]);
    }

    public function getCards(): Collection
    {
        return $this->drillDown()->levels($this->department())->map(fn (array $row): array => [
            'title' => $row['label'],
            'subtitle' => null,
            'count' => $row['courses'],
            'unit' => 'Course',
            'url' => CbtTestResource::getUrl('courses', ['department' => $this->departmentKey, 'level' => $row['code'] ?? '~']),
            'badge' => null,
        ]);
    }
}
