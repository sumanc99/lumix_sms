<?php

namespace App\Filament\Resources\Students\Pages;

use App\Filament\Resources\Students\StudentResource;
use App\Models\Department;
use App\Models\Student;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Illuminate\Database\Eloquent\Collection;

/**
 * Step 1 of Department -> Level -> Students: the Admin's school departments.
 */
class SelectDepartment extends Page
{
    protected static string $resource = StudentResource::class;

    protected string $view = 'filament.resources.students.pages.select-department';

    protected static ?string $title = 'Students';

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('viewAny', Student::class) ?? false;
    }

    /**
     * @return Collection<int, Department>
     */
    public function getDepartments(): Collection
    {
        $schoolId = auth()->user()->school_id;

        return Department::query()
            ->where('school_id', $schoolId)
            ->with('faculty')
            ->withCount(['students' => fn ($query) => $query->where('school_id', $schoolId)])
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
                ->url(fn (): string => StudentResource::getUrl('bulk-create')),
            Action::make('create')
                ->label('New student')
                ->url(fn (): string => StudentResource::getUrl('create')),
        ];
    }
}
