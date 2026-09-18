<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\Department;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;

/**
 * Step 2 of Department -> Staff: the staff of one department.
 */
class ListUsers extends ListRecords
{
    /** URL placeholder for staff that have no department. */
    public const NO_DEPARTMENT = '~';

    protected static string $resource = UserResource::class;

    #[Locked]
    public ?int $departmentId = null;

    public function mount(int|string $department = self::NO_DEPARTMENT): void
    {
        // Resolved inside the Admin's school, so another school's department id is a 404.
        $this->departmentId = $department === self::NO_DEPARTMENT
            ? null
            : $this->getDepartment((int) $department)->getKey();

        parent::mount();
    }

    public function getDepartment(int $id): Department
    {
        return Department::query()
            ->where('school_id', auth()->user()->school_id)
            ->findOrFail($id);
    }

    protected function getDepartmentName(): string
    {
        return $this->departmentId === null ? 'No department' : $this->getDepartment($this->departmentId)->name;
    }

    /**
     * The resource query is already limited to the Admin's school; this only narrows it further.
     */
    protected function getTableQuery(): Builder
    {
        return parent::getTableQuery()->where(
            fn (Builder $query) => $this->departmentId === null
                ? $query->whereNull('department_id')
                : $query->where('department_id', $this->departmentId),
        );
    }

    public function getTitle(): string|Htmlable
    {
        return $this->getDepartmentName();
    }

    public function getBreadcrumbs(): array
    {
        return [
            UserResource::getUrl('index') => 'Staffs',
            $this->getDepartmentName(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('bulkCreate')
                ->label('Add in bulk')
                ->url(fn (): string => UserResource::getUrl('bulk-create')),
            CreateAction::make(),
        ];
    }
}
