<?php

namespace App\Filament\Resources\Students\Pages;

use App\Filament\Resources\Students\StudentResource;
use App\Models\Department;
use App\Models\Student;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Collection;

/**
 * Step 1 of Department -> Level -> Students: the Admin's school departments.
 */
class SelectDepartment extends Page
{
    protected static string $resource = StudentResource::class;

    protected string $view = 'filament.drilldown.cards-by-programme';

    protected static ?string $title = 'Students';

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('viewAny', Student::class) ?? false;
    }

    /**
     * Departments grouped by programme_type ('degree', 'diploma', or 'none'
     * for departments not yet tagged), so Diploma and Degree stay visually
     * apart - same grouping used across the rest of the system.
     *
     * @return Collection<string, Collection<int, array{title: string, subtitle: string|null, count: int, unit: string, url: string, badge: string|null, section: string}>>
     */
    public function getCardsByProgramme(): Collection
    {
        $schoolId = auth()->user()->school_id;

        $departments = Department::query()
            ->where('school_id', $schoolId)
            ->with('faculty')
            ->withCount(['students' => fn ($query) => $query->where('school_id', $schoolId)])
            ->orderBy('name')
            ->get();

        return $departments
            ->map(fn (Department $department): array => [
                'title' => $department->labelWithProgramme(),
                'subtitle' => $department->faculty?->name,
                'count' => $department->students_count,
                'unit' => 'Student',
                'url' => StudentResource::getUrl('levels', ['department' => $department->getKey()]),
                'badge' => null,
                'section' => $department->programme_type ?: 'none',
            ])
            ->groupBy('section');
    }

    public function getEmptyMessage(): string
    {
        return 'No departments have been added to your school yet.';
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
                ->url(fn (): string => StudentResource::getUrl('bulk-create')),
            Action::make('create')
                ->label('New student')
                ->url(fn (): string => StudentResource::getUrl('create')),
        ];
    }
}
