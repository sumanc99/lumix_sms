<?php

namespace App\Filament\Staff\Resources\CbtTests\Pages;

use App\Filament\Staff\Resources\CbtTests\CbtDrillDown;
use App\Filament\Staff\Resources\CbtTests\CbtTestActions;
use App\Filament\Staff\Resources\CbtTests\CbtTestResource;
use App\Models\CbtTest;
use App\Models\Course;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;

/**
 * Last step: the CBTs of one course. The course is resolved against the
 * courses this user may reach, and the CBT list is the resource's own scoped
 * query narrowed to that course.
 */
class ListCbtTests extends ListRecords
{
    protected static string $resource = CbtTestResource::class;

    #[Locked]
    public int $courseId;

    public function mount(int|string $course = 0): void
    {
        $this->courseId = CbtTestResource::getDrillDown()->resolveCourse($course)->getKey();

        parent::mount();
    }

    protected function getCourse(): Course
    {
        return CbtTestResource::getDrillDown()->resolveCourse($this->courseId);
    }

    protected function getTableQuery(): Builder
    {
        return parent::getTableQuery()->where('course_id', $this->courseId);
    }

    public function getTitle(): string|Htmlable
    {
        $course = $this->getCourse();

        return "{$course->code} — CBTs";
    }

    public function getSubheading(): string|Htmlable|null
    {
        $course = $this->getCourse();
        $drillDown = CbtTestResource::getDrillDown();

        return 'Department: '.($course->department?->name ?? 'Shared electives').' · Level: '.$drillDown->levelName($course->level_code).' · Course: '.$course->code.' '.$course->title;
    }

    public function getBreadcrumbs(): array
    {
        $course = $this->getCourse();
        $department = $course->department_id ?? CbtDrillDown::SHARED;

        return [
            CbtTestResource::getUrl('index') => 'CBT Tests',
            CbtTestResource::getUrl('levels', ['department' => $department]) => $course->department?->name ?? 'Shared electives',
            CbtTestResource::getUrl('courses', ['department' => $department, 'level' => $course->level_code ?: '~']) => CbtTestResource::getDrillDown()->levelName($course->level_code),
            $course->code,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')
                ->label('New CBT')
                ->icon('heroicon-o-plus')
                ->url(fn (): string => CbtTestResource::getUrl('create', ['course' => $this->courseId]))
                ->visible(fn (): bool => auth()->user()->can('create', CbtTest::class)
                    && (auth()->user()->isAdmin() || auth()->user()->can('generateSheets', $this->getCourse()))),
            CbtTestActions::downloadTemplate(),
        ];
    }
}
