<?php

namespace App\Filament\Resources\Departments\Pages;

use App\Filament\Resources\Departments\DepartmentResource;
use App\Models\Department;
use App\Models\Faculty;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Collection;

/**
 * Step 1 of Faculty -> Departments: the Admin's school faculties, grouped by
 * programme section (Degree / Diploma).
 */
class SelectFaculty extends Page
{
    protected static string $resource = DepartmentResource::class;

    protected string $view = 'filament.drilldown.cards-by-programme';

    protected static ?string $title = 'Departments';

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('viewAny', Department::class) ?? false;
    }

    /**
     * Faculties grouped by programme_type ('degree', 'diploma', or 'none' for
     * faculties not yet tagged), so Diploma and Degree stay visually apart -
     * same grouping used across the rest of the system.
     *
     * @return Collection<string, Collection<int, array{title: string, subtitle: string|null, count: int, unit: string, url: string, badge: string|null, section: string}>>
     */
    public function getCardsByProgramme(): Collection
    {
        $schoolId = auth()->user()->school_id;

        $faculties = Faculty::query()
            ->where('school_id', $schoolId)
            ->withCount(['departments' => fn ($query) => $query->where('school_id', $schoolId)])
            ->orderBy('name')
            ->get();

        return $faculties
            ->map(fn (Faculty $faculty): array => [
                'title' => $faculty->labelWithProgramme(),
                'subtitle' => null,
                'count' => $faculty->departments_count,
                'unit' => 'Department',
                'url' => DepartmentResource::getListUrl($faculty->getKey()),
                'badge' => null,
                'section' => $faculty->programme_type ?: 'none',
            ])
            ->groupBy('section');
    }

    public function getEmptyMessage(): string
    {
        return 'No faculties have been added to your school yet.';
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('bulkCreate')
                ->label('Add in bulk')
                ->url(fn (): string => DepartmentResource::getUrl('bulk-create')),
            Action::make('create')
                ->label('New department')
                ->url(fn (): string => DepartmentResource::getUrl('create')),
        ];
    }
}
