<?php

namespace App\Filament\Staff\Resources\Students\Pages;

use App\Filament\Staff\Resources\Students\StudentResource;
use App\Models\Student;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/**
 * Step 2 of Department -> Level -> Students: the levels that have students
 * this user may see in the chosen department.
 */
class SelectLevel extends Page
{
    protected static string $resource = StudentResource::class;

    protected string $view = 'filament.staff.resources.students.pages.select-level';

    #[Locked]
    public int $departmentId;

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('viewAny', Student::class) ?? false;
    }

    public function mount(int|string $department): void
    {
        $this->departmentId = StudentResource::resolveDepartment($department)->getKey();
    }

    public function getTitle(): string|Htmlable
    {
        return StudentResource::resolveDepartment($this->departmentId)->name;
    }

    /**
     * @return Collection<int, array{code: string|null, label: string, count: int}>
     */
    public function getLevels(): Collection
    {
        return StudentResource::getLevelCounts($this->departmentId);
    }

    public function getBreadcrumbs(): array
    {
        $department = StudentResource::resolveDepartment($this->departmentId)->name;

        // An HOD has no department picker to go back to.
        return StudentResource::getFixedDepartmentId() !== null
            ? [$department]
            : [StudentResource::getUrl('index') => 'Students', $department];
    }

    protected function getHeaderActions(): array
    {
        return [
            StudentResource::makeAllocateAction($this->departmentId),
            Action::make('create')
                ->label('New student')
                ->url(fn (): string => StudentResource::getUrl('create'))
                ->visible(fn (): bool => auth()->user()->can('create', Student::class)),
        ];
    }
}
