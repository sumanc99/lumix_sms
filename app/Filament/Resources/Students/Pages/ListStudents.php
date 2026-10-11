<?php

namespace App\Filament\Resources\Students\Pages;

use App\Filament\Resources\Students\StudentResource;
use App\Models\Department;
use App\Models\Level;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;

/**
 * Step 3 of Department -> Level -> Students: the students of one department and level.
 */
class ListStudents extends ListRecords
{
    /** URL placeholder for students that have no level set. */
    public const NO_LEVEL = '~';

    protected static string $resource = StudentResource::class;

    #[Locked]
    public int $departmentId;

    #[Locked]
    public string $levelCode;

    public function mount(int|string $department = 0, string $level = self::NO_LEVEL): void
    {
        // Resolved inside the Admin's school, so another school's department id is a 404.
        $this->departmentId = $this->getDepartment($department)->getKey();
        $this->levelCode = $level;

        parent::mount();
    }

    public function getDepartment(int|string|null $id = null): Department
    {
        return Department::query()
            ->where('school_id', auth()->user()->school_id)
            ->findOrFail($id ?? $this->departmentId);
    }

    protected function getLevelName(): string
    {
        if ($this->levelCode === self::NO_LEVEL) {
            return 'No level set';
        }

        return Level::query()
            ->where('school_id', auth()->user()->school_id)
            ->where('code', $this->levelCode)
            ->value('name') ?? $this->levelCode;
    }

    /**
     * The resource query is already limited to the Admin's school; this only narrows it further.
     */
    protected function getTableQuery(): Builder
    {
        return parent::getTableQuery()
            ->where('department_id', $this->departmentId)
            ->when(
                $this->levelCode === self::NO_LEVEL,
                fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNull('level')->orWhere('level', '')),
                fn (Builder $query) => $query->where('level', $this->levelCode),
            );
    }

    public function getTitle(): string|Htmlable
    {
        return $this->getDepartment()->labelWithProgramme().' — '.$this->getLevelName();
    }

    public function getBreadcrumbs(): array
    {
        return [
            StudentResource::getUrl('index') => 'Students',
            StudentResource::getUrl('levels', ['department' => $this->departmentId]) => $this->getDepartment()->labelWithProgramme(),
            $this->getLevelName(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('bulkCreate')
                ->label('Add in bulk')
                ->url(fn (): string => StudentResource::getUrl('bulk-create')),
            CreateAction::make(),
        ];
    }
}
