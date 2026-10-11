<?php

namespace App\Filament\Resources\Concerns\DrillDown;

use App\Models\Faculty;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/**
 * Step 2: the departments of one faculty.
 */
abstract class DepartmentStepPage extends DrillDownStepPage
{
    protected string $view = 'filament.drilldown.cards-by-programme';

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
        return $this->faculty()->labelWithProgramme();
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

        $departmentCards = static::drillDownSource()->departments($this->facultyId)->map(fn (array $row): array => [
            'title' => $row['department']->labelWithProgramme(),
            'subtitle' => $row['department']->code,
            'count' => $row['count'],
            'unit' => $resource::getDrillDownUnit(),
            'url' => $resource::getUrl('levels', ['department' => $row['department']->getKey()]),
            'badge' => $resource::getDrillDownBadge($row['attention']),
            'section' => $row['department']->programme_type ?: 'none',
        ]);

        $electiveCards = collect($resource::getDrillDownExtraCards('department', $this->facultyId))
            ->map(fn (array $card): array => $card + ['section' => 'elective']);

        return $departmentCards->concat($electiveCards);
    }

    /**
     * The same cards as getCards(), grouped so Degree and Diploma
     * departments stay visually apart - same grouping as the Students
     * screen - with shared electives and any department with no
     * programme_type set kept in their own sections.
     *
     * @return Collection<string, Collection<int, array{title: string, subtitle: string|null, count: int, unit: string, url: string, badge: string|null, section: string}>>
     */
    public function getCardsByProgramme(): Collection
    {
        return $this->getCards()->groupBy('section');
    }

    public function getEmptyMessage(): string
    {
        return static::getResource()::getDrillDownEmptyMessage();
    }
}
