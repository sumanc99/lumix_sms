<?php

namespace App\Filament\Resources\Departments\Pages;

use App\Filament\Resources\Departments\DepartmentResource;
use App\Models\Department;
use App\Models\Faculty;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Illuminate\Database\Eloquent\Collection;

/**
 * Step 1 of Faculty -> Departments: the Admin's school faculties.
 */
class SelectFaculty extends Page
{
    protected static string $resource = DepartmentResource::class;

    protected string $view = 'filament.resources.departments.pages.select-faculty';

    protected static ?string $title = 'Departments';

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('viewAny', Department::class) ?? false;
    }

    /**
     * @return Collection<int, Faculty>
     */
    public function getFaculties(): Collection
    {
        $schoolId = auth()->user()->school_id;

        return Faculty::query()
            ->where('school_id', $schoolId)
            ->withCount(['departments' => fn ($query) => $query->where('school_id', $schoolId)])
            ->orderBy('name')
            ->get();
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
