<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Resources\Concerns\HandlesCourseScope;
use App\Filament\Resources\CourseEquivalenceGroups\CourseEquivalenceGroupResource;
use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Staff\Resources\Courses\CourseSheetActions;
use App\Models\CourseEquivalenceGroup;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditCourse extends EditRecord
{
    use HandlesCourseScope;

    protected static string $resource = CourseResource::class;

    /**
     * Filament nulls $this->record right after a successful delete, before
     * successRedirectUrl is evaluated, so the destination has to be captured
     * earlier - in ->before(), while the record still exists. It's stored
     * here rather than in a local variable closed over by both callbacks,
     * because getHeaderActions() is rebuilt more than once per request, so
     * the two closures can end up on different Action instances; a property
     * on $this is shared by all of them.
     */
    protected ?string $deleteRedirectUrl = null;

    protected function getHeaderActions(): array
    {
        return [
            CourseSheetActions::group(fn () => $this->getRecord()),
            // the group this course counts as the same as, or a new one starting from it
            Action::make('equivalence')
                ->label(fn (): string => ($group = $this->getRecord()->equivalenceGroups()->first()) !== null ? "Equivalent courses: {$group->name}" : 'Make equivalent to…')
                ->icon(Heroicon::OutlinedLink)
                ->color('gray')
                ->visible(fn (): bool => auth()->user()->can('create', CourseEquivalenceGroup::class))
                ->url(fn (): string => ($group = $this->getRecord()->equivalenceGroups()->first()) !== null
                    ? CourseEquivalenceGroupResource::getUrl('view', ['record' => $group])
                    : CourseEquivalenceGroupResource::getUrl('create', ['course' => $this->getRecord()->id])),
            // the policy refuses a course with registrations; show why instead of hiding it
            DeleteAction::make()
                ->authorizationTooltip()
                ->before(function (): void {
                    $this->deleteRedirectUrl = $this->listUrl();
                })
                ->successRedirectUrl(fn (): string => $this->deleteRedirectUrl),
        ];
    }

    protected function getRedirectUrl(): ?string
    {
        return $this->listUrl();
    }

    protected function listUrl(): string
    {
        return CourseResource::getCourseListUrl($this->getRecord());
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return $this->fillScope($data);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->extractScope($data);
    }

    protected function afterSave(): void
    {
        $this->syncEligibleDepartments();
    }
}
