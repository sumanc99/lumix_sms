<?php

namespace App\Filament\Resources\Concerns\DrillDown;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;

/**
 * Step 1: faculties.
 */
abstract class FacultyStepPage extends DrillDownStepPage
{
    protected string $view = 'filament.drilldown.cards-by-programme';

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

        $facultyCards = static::drillDownSource()->faculties()->map(fn (array $row): array => [
            'title' => $row['faculty']->labelWithProgramme(),
            'subtitle' => null,
            'count' => $row['count'],
            'unit' => $resource::getDrillDownUnit(),
            'url' => $resource::getUrl('departments', ['faculty' => $row['faculty']->getKey()]),
            'badge' => $resource::getDrillDownBadge($row['attention']),
            'section' => $row['faculty']->programme_type ?: 'none',
        ]);

        $extraCards = collect($resource::getDrillDownExtraCards('faculty'))
            ->map(fn (array $card): array => $card + ['section' => 'elective']);

        return $facultyCards->concat($extraCards);
    }

    /**
     * The same cards as getCards(), grouped so Degree and Diploma faculties
     * stay visually apart - same grouping as the Students screen - with
     * shared electives and any faculty with no programme_type set kept in
     * their own sections.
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
