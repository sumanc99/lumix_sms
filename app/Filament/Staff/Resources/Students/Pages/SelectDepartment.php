<?php

namespace App\Filament\Staff\Resources\Students\Pages;

use App\Filament\Staff\Resources\Students\StudentResource;
use App\Models\Department;
use App\Models\Student;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Step 1 of Department -> Level -> Students.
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
     * Departments that hold students this user may see, grouped by
     * programme_type ('degree', 'diploma', or 'none' for departments not yet
     * tagged), so Diploma and Degree stay visually apart - same grouping as
     * the Admin panel's own Students screen.
     *
     * @return Collection<string, Collection<int, array{title: string, subtitle: string|null, count: int, unit: string, url: string, badge: string|null, section: string}>>
     */
    public function getCardsByProgramme(): Collection
    {
        $counts = StudentResource::getEloquentQuery()
            ->reorder()
            ->selectRaw('department_id, count(*) as total')
            ->groupBy('department_id')
            ->pluck('total', 'department_id');

        $departments = Department::query()
            ->where('school_id', auth()->user()->school_id)
            ->whereIn('id', $counts->keys())
            ->with('faculty')
            ->withCount(['students' => fn (Builder $query) => $query->where('school_id', auth()->user()->school_id)])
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
        return 'There are no students to show yet.';
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')
                ->label('New student')
                ->url(fn (): string => StudentResource::getUrl('create'))
                ->visible(fn (): bool => auth()->user()->can('create', Student::class)),
        ];
    }
}
