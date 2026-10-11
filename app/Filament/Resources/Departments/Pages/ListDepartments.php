<?php

namespace App\Filament\Resources\Departments\Pages;

use App\Filament\Resources\Departments\DepartmentResource;
use App\Models\Faculty;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;

/**
 * Step 2 of Faculty -> Departments: the departments of one faculty.
 */
class ListDepartments extends ListRecords
{
    protected static string $resource = DepartmentResource::class;

    #[Locked]
    public int $facultyId;

    public function mount(int|string $faculty = 0): void
    {
        // Resolved inside the Admin's school, so another school's faculty id is a 404.
        $this->facultyId = $this->getFaculty($faculty)->getKey();

        parent::mount();
    }

    public function getFaculty(int|string|null $id = null): Faculty
    {
        return Faculty::query()
            ->where('school_id', auth()->user()->school_id)
            ->findOrFail($id ?? $this->facultyId);
    }

    /**
     * The resource query is already limited to the Admin's school; this only narrows it further.
     */
    protected function getTableQuery(): Builder
    {
        return parent::getTableQuery()->where('faculty_id', $this->facultyId);
    }

    public function getTitle(): string|Htmlable
    {
        return $this->getFaculty()->labelWithProgramme();
    }

    public function getBreadcrumbs(): array
    {
        return [
            DepartmentResource::getUrl('index') => 'Departments',
            $this->getFaculty()->labelWithProgramme(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('bulkCreate')
                ->label('Add in bulk')
                ->url(fn (): string => DepartmentResource::getUrl('bulk-create')),
            CreateAction::make(),
        ];
    }
}
