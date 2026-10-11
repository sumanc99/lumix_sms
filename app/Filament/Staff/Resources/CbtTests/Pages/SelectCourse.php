<?php

namespace App\Filament\Staff\Resources\CbtTests\Pages;

use App\Filament\Staff\Resources\CbtTests\CbtTestResource;
use App\Models\Department;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/**
 * Step 3: the courses of one department and level.
 */
class SelectCourse extends CbtStepPage
{
    #[Locked]
    public string $departmentKey;

    #[Locked]
    public string $levelCode;

    public function mount(string $department, string $level): void
    {
        $this->drillDown()->resolveDepartment($department);
        $this->departmentKey = $department;
        $this->levelCode = $level;
    }

    protected function department(): ?Department
    {
        return $this->drillDown()->resolveDepartment($this->departmentKey);
    }

    protected function levelName(): string
    {
        return $this->drillDown()->levelName($this->levelCode === '~' ? null : $this->levelCode);
    }

    public function getTitle(): string|Htmlable
    {
        return ($this->department()?->labelWithProgramme() ?? 'Shared electives').' — '.$this->levelName();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Department: '.($this->department()?->labelWithProgramme() ?? 'Shared electives').' · Level: '.$this->levelName().' · Choose a course';
    }

    public function getBreadcrumbs(): array
    {
        return $this->crumbs([
            [$this->department()?->labelWithProgramme() ?? 'Shared electives', CbtTestResource::getUrl('levels', ['department' => $this->departmentKey])],
            [$this->levelName(), null],
        ]);
    }

    public function getCards(): Collection
    {
        return $this->drillDown()->courses($this->department(), $this->levelCode === '~' ? '' : $this->levelCode)->map(fn (array $row): array => [
            'title' => $row['course']->code,
            'subtitle' => $row['course']->title,
            'count' => $row['cbts'],
            'unit' => 'CBT',
            'url' => CbtTestResource::getUrl('list', ['course' => $row['course']->id]),
            'badge' => null,
        ]);
    }
}
