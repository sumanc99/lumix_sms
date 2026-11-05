<?php

namespace App\Filament\Resources\CourseEquivalenceGroups\Pages;

use App\Actions\Results\ManageCourseEquivalences;
use App\Filament\Resources\CourseEquivalenceGroups\CourseEquivalenceGroupResource;
use App\Models\Course;
use App\Models\CourseEquivalenceGroup;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/**
 * A group, its courses and its history. Every change asks for a reason and
 * goes through ManageCourseEquivalences.
 */
class ViewCourseEquivalenceGroup extends ViewRecord
{
    protected static string $resource = CourseEquivalenceGroupResource::class;

    protected function getHeaderActions(): array
    {
        $group = fn (): CourseEquivalenceGroup => $this->getRecord();
        $canManage = fn (): bool => auth()->user()->can('update', $group());
        $reason = fn (string $label = 'Reason'): Textarea => Textarea::make('reason')->label($label)->required()->rows(2);

        return [
            Action::make('addCourse')
                ->modalDescription('Compiled results of the courses involved follow: the students\' cumulative figures are restated and recorded.')
                ->label('Add course')
                ->icon(Heroicon::OutlinedPlus)
                ->visible($canManage)
                ->schema(fn (): array => [
                    Select::make('course_id')
                        ->label('Course')
                        ->options(fn (): array => CourseEquivalenceGroupResource::availableCourses($group()->programme_type))
                        ->searchable()
                        ->required(),
                    $reason(),
                ])
                ->action(fn (array $data) => $this->change(fn (ManageCourseEquivalences $manage) => $manage->add($group(), (int) $data['course_id'], $data['reason'], auth()->user()), 'Course added')),
            Action::make('removeCourse')
                ->modalDescription('Compiled results of the courses involved follow: the students\' cumulative figures are restated and recorded.')
                ->label('Remove course')
                ->icon(Heroicon::OutlinedMinus)
                ->color('gray')
                ->visible($canManage)
                ->schema(fn (): array => [
                    Select::make('course_id')
                        ->label('Course')
                        ->options(fn (): array => $group()->courses()->with('department')->get()->mapWithKeys(fn (Course $course): array => [$course->id => CourseEquivalenceGroupResource::courseLabel($course)])->all())
                        ->required(),
                    $reason(),
                ])
                ->action(fn (array $data) => $this->change(fn (ManageCourseEquivalences $manage) => $manage->remove($group(), (int) $data['course_id'], $data['reason'], auth()->user()), 'Course removed')),
            Action::make('rename')
                ->label('Rename')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->color('gray')
                ->visible($canManage)
                ->fillForm(fn (): array => ['name' => $group()->name])
                ->schema(fn (): array => [TextInput::make('name')->required()->maxLength(255), $reason()])
                ->action(fn (array $data) => $this->change(fn (ManageCourseEquivalences $manage) => $manage->rename($group(), $data['name'], $data['reason'], auth()->user()), 'Group renamed')),
            Action::make('deleteGroup')
                ->label('Delete group')
                ->icon(Heroicon::OutlinedTrash)
                ->color('danger')
                ->visible($canManage)
                ->requiresConfirmation()
                ->modalDescription('Its courses will count as separate courses again. The history is kept. Compiled results of these courses follow: the students\' cumulative figures are restated and recorded.')
                ->schema(fn (): array => [$reason()])
                ->action(function (array $data) use ($group): void {
                    if ($this->change(fn (ManageCourseEquivalences $manage) => $manage->delete($group(), $data['reason'], auth()->user()), 'Group deleted')) {
                        $this->redirect(CourseEquivalenceGroupResource::getUrl('index'));
                    }
                }),
        ];
    }

    /**
     * @param  callable(ManageCourseEquivalences): void  $change
     */
    protected function change(callable $change, string $done): bool
    {
        try {
            $change(app(ManageCourseEquivalences::class));
        } catch (DomainException $exception) {
            Notification::make()->danger()->title('Not changed')->body($exception->getMessage())->persistent()->send();

            return false;
        }

        $this->getRecord()->refresh();
        Notification::make()->success()->title($done)->send();

        return true;
    }
}
