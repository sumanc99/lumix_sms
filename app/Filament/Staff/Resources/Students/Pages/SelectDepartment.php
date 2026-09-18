<?php

namespace App\Filament\Staff\Resources\Students\Pages;

use App\Filament\Staff\Resources\Students\StudentResource;
use App\Models\Department;
use App\Models\Student;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Collection;

/**
 * Step 1 of Department -> Level -> Students. An HOD works in a single
 * department, so they skip straight to its levels.
 */
class SelectDepartment extends Page
{
    protected static string $resource = StudentResource::class;

    protected string $view = 'filament.staff.resources.students.pages.select-department';

    protected static ?string $title = 'Students';

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('viewAny', Student::class) ?? false;
    }

    public function mount(): void
    {
        $departmentId = StudentResource::getFixedDepartmentId();

        if ($departmentId !== null) {
            $this->redirect(StudentResource::getUrl('levels', ['department' => $departmentId]));
        }
    }

    /**
     * Departments that hold students this user may see, with those counts.
     *
     * @return Collection<int, array{department: Department, count: int}>
     */
    public function getDepartments(): Collection
    {
        $counts = StudentResource::getEloquentQuery()
            ->reorder()
            ->selectRaw('department_id, count(*) as total')
            ->groupBy('department_id')
            ->pluck('total', 'department_id');

        return Department::query()
            ->where('school_id', auth()->user()->school_id)
            ->whereIn('id', $counts->keys())
            ->with('faculty')
            ->orderBy('name')
            ->get()
            ->map(fn (Department $department): array => [
                'department' => $department,
                'count' => (int) $counts[$department->getKey()],
            ]);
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
