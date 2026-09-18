<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\Department;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Step 1 of Department -> Staff: the Admin's school departments.
 */
class SelectDepartment extends Page
{
    protected static string $resource = UserResource::class;

    protected string $view = 'filament.resources.users.pages.select-department';

    protected static ?string $title = 'Staffs';

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('viewAny', User::class) ?? false;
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
            ->withCount(['users' => fn (Builder $query) => $query
                ->where('school_id', $schoolId)
                ->whereDoesntHave('roles', fn (Builder $roles) => $roles->where('name', 'Super Admin'))])
            ->orderBy('name')
            ->get();
    }

    /**
     * Staff of this school who are not assigned to any department.
     */
    public function getUnassignedCount(): int
    {
        return UserResource::getEloquentQuery()->whereNull('department_id')->count();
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
                ->url(fn (): string => UserResource::getUrl('bulk-create')),
            Action::make('create')
                ->label('New staff')
                ->url(fn (): string => UserResource::getUrl('create')),
        ];
    }
}
