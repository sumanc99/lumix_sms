<?php

namespace App\Filament\Resources\Students\Pages;

use App\Filament\Resources\Students\StudentResource;
use App\Models\Department;
use App\Models\Student;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/**
 * Step 2 of Department -> Level -> Students: the levels that have students
 * in the chosen department.
 */
class SelectLevel extends Page
{
    protected static string $resource = StudentResource::class;

    protected string $view = 'filament.resources.students.pages.select-level';

    #[Locked]
    public int $departmentId;

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('viewAny', Student::class) ?? false;
    }

    public function mount(int|string $department): void
    {
        // Resolved inside the Admin's school, so another school's department id is a 404.
        $this->departmentId = $this->getDepartment($department)->getKey();
    }

    public function getDepartment(int|string|null $id = null): Department
    {
        return Department::query()
            ->where('school_id', auth()->user()->school_id)
            ->findOrFail($id ?? $this->departmentId);
    }

    public function getTitle(): string|Htmlable
    {
        return $this->getDepartment()->labelWithProgramme();
    }

    /**
     * @return Collection<int, array{code: string|null, label: string, count: int}>
     */
    public function getLevels(): Collection
    {
        return $this->getDepartment()
            ->studentCountsByLevel(auth()->user()->school_id)
            ->filter(fn (array $level): bool => $level['count'] > 0)
            ->values();
    }

    public function getBreadcrumbs(): array
    {
        return [
            StudentResource::getUrl('index') => 'Students',
            $this->getDepartment()->labelWithProgramme(),
        ];
    }
}
