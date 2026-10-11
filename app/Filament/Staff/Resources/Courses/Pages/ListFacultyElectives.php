<?php

namespace App\Filament\Staff\Resources\Courses\Pages;

use App\Filament\Resources\Concerns\DrillDown\IsSharedElectiveList;
use App\Filament\Staff\Resources\Courses\CourseResource;
use App\Models\Faculty;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;

/**
 * Electives shared by the departments of one faculty (not owned by any one department).
 */
class ListFacultyElectives extends ListRecords
{
    use IsSharedElectiveList;

    protected static string $resource = CourseResource::class;

    #[Locked]
    public int $facultyId;

    public function mount(int|string $faculty = 0): void
    {
        $this->facultyId = $this->resolveElectiveFaculty($faculty)->getKey();

        parent::mount();
    }

    protected function getFaculty(): Faculty
    {
        return $this->resolveElectiveFaculty($this->facultyId);
    }

    protected function getTableQuery(): Builder
    {
        return parent::getTableQuery()->facultyElectives()->where('faculty_id', $this->facultyId);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Faculty electives — '.$this->getFaculty()->labelWithProgramme();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Faculty: '.$this->getFaculty()->labelWithProgramme().' · Shared by the departments of this faculty';
    }

    public function getBreadcrumbs(): array
    {
        return $this->electiveBreadcrumbs($this->getFaculty(), 'Faculty electives');
    }
}
