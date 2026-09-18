<?php

namespace App\Filament\Resources\Concerns;

use App\Filament\Resources\Concerns\DrillDown\HasDrillDownContext;
use App\Models\CourseRegistrationSubmission;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * The last step of Faculty -> Department -> Level -> Students -> Course
 * registration: one student's submitted course list, with Approve / Reject.
 * The record is resolved through the resource's scoped query (so another
 * department's or school's list is a 404) and every action is authorised
 * again on the server.
 */
trait ReviewsCourseRegistration
{
    use HasDrillDownContext;
    use InteractsWithRecord;

    protected string $view = 'filament.drilldown.review-course-registration';

    public static function canAccess(array $parameters = []): bool
    {
        return static::getResource()::canViewAny();
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(auth()->user()->can('view', $this->record), 403);
    }

    public function getSubmission(): CourseRegistrationSubmission
    {
        return $this->getRecord();
    }

    public function getTitle(): string|Htmlable
    {
        return $this->getSubmission()->student->name;
    }

    public function getSubheading(): string|Htmlable|null
    {
        $student = $this->getSubmission()->student;
        $source = static::drillDownSource();

        return $this->contextLine($student->faculty, $student->department, $source->levelName($student->level ?: $source::NO_LEVEL));
    }

    public function getBreadcrumbs(): array
    {
        $student = $this->getSubmission()->student;
        $source = static::drillDownSource();
        $resource = static::getResource();

        return $this->contextBreadcrumbs(
            $student->faculty,
            $student->department,
            $source->levelName($student->level ?: $source::NO_LEVEL),
            $resource::getListUrl($student->department_id, $student->level),
            $student->name,
        );
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        $submission = $this->getSubmission();
        $awaiting = fn (): bool => $this->getSubmission()->status === CourseRegistrationSubmission::SUBMITTED;

        return [
            Action::make('approve')
                ->label('Approve')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible($awaiting)
                ->authorize(fn (): bool => auth()->user()->can('approve', $submission))
                ->requiresConfirmation()
                ->modalDescription('This approves every course on the student\'s list and locks it.')
                ->action(fn () => $this->review(fn () => $submission->approve(auth()->user()), 'Course list approved')),
            Action::make('reject')
                ->label('Reject')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->visible($awaiting)
                ->authorize(fn (): bool => auth()->user()->can('reject', $submission))
                ->schema([
                    Textarea::make('reason')
                        ->required()
                        ->maxLength(1000)
                        ->helperText('The student sees this and can change their list and resubmit.'),
                ])
                ->action(fn (array $data) => $this->review(fn () => $submission->reject(auth()->user(), $data['reason']), 'Course list sent back to the student')),
        ];
    }

    protected function review(callable $change, string $message): void
    {
        try {
            $change();
        } catch (DomainException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()->title($message)->send();

        $student = $this->getSubmission()->student;

        $this->redirect(static::getResource()::getListUrl($student->department_id, $student->level));
    }
}
