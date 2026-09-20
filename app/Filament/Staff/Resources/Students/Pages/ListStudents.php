<?php

namespace App\Filament\Staff\Resources\Students\Pages;

use App\Filament\Staff\Resources\Students\StudentResource;
use App\Models\Level;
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
        $this->departmentId = StudentResource::resolveDepartment($department)->getKey();
        $this->levelCode = $level;

        parent::mount();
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
     * The resource query already applies this user's role scope (school, own
     * department, or taught courses); this only narrows it further.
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
        return StudentResource::resolveDepartment($this->departmentId)->name.' — '.$this->getLevelName();
    }

    public function getBreadcrumbs(): array
    {
        $department = StudentResource::resolveDepartment($this->departmentId)->name;
        $levels = StudentResource::getUrl('levels', ['department' => $this->departmentId]);

        return [
            ...(StudentResource::getFixedDepartmentId() !== null ? [] : [StudentResource::getUrl('index') => 'Students']),
            $levels => $department,
            $this->getLevelName(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            // Students without a level have no level list to print and no core courses to allocate.
            ...($this->levelCode === self::NO_LEVEL ? [] : [
                StudentResource::makePrintListAction($this->departmentId, $this->levelCode),
                StudentResource::makeAllocateAction($this->departmentId, $this->levelCode),
            ]),
            CreateAction::make(),
        ];
    }
}
