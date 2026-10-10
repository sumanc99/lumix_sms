<?php

namespace App\Filament\Student\Pages;

use App\Actions\GenerateApprovedCoursesPdf;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistrationSubmission;
use App\Models\Level;
use App\Models\Student;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * The student's course list for the current session: core courses come from
 * the department, the student adds electives and carryovers, then submits the
 * whole list to the Admin for approval.
 */
class CourseRegistration extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Course Registration';

    protected string $view = 'filament.student.pages.course-registration';

    // hidden from the sidebar for now: the student panel shows only CBT Tests.
    // Still reachable directly and fully functional - nothing here is removed.
    protected static bool $shouldRegisterNavigation = false;

    public function getStudent(): Student
    {
        return Filament::auth()->user();
    }

    public function getSession(): ?AcademicSession
    {
        return AcademicSession::currentFor($this->getStudent()->school_id);
    }

    public function getSubmission(): ?CourseRegistrationSubmission
    {
        $session = $this->getSession();

        return $session ? CourseRegistrationSubmission::forStudent($this->getStudent(), $session) : null;
    }

    /**
     * @return array<string, string> level names keyed by level code
     */
    public function getLevelNames(): array
    {
        return Level::optionsForSchool($this->getStudent()->school_id);
    }

    protected function getHeaderActions(): array
    {
        $submission = $this->getSubmission();

        if ($submission?->status === CourseRegistrationSubmission::APPROVED) {
            return [$this->printAction()];
        }

        if (! $submission || ! $submission->isEditable()) {
            return [];
        }

        return [
            Action::make('loadCoreCourses')
                ->label('Load my core courses')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn () => $this->attempt(function () use ($submission): void {
                    $added = $submission->allocateCoreCourses();

                    Notification::make()->success()->title($added > 0 ? "{$added} core course(s) added" : 'Your core courses are already on your list')->send();
                })),
            Action::make('addCourses')
                ->label('Add courses')
                ->icon(Heroicon::OutlinedPlus)
                ->schema([
                    Select::make('courses')
                        ->label('Courses')
                        ->multiple()
                        ->searchable()
                        ->required()
                        ->options(fn (): array => $submission->eligibleCourses()->get()
                            ->mapWithKeys(fn (Course $course): array => [
                                $course->id => "{$course->code} — {$course->title} ({$this->levelLabel($course)})",
                            ])->all())
                        ->helperText('Courses from your level or lower. Lower-level courses are registered as carryovers.'),
                ])
                ->action(fn (array $data) => $this->attempt(function () use ($submission, $data): void {
                    foreach (Course::query()->whereKey($data['courses'])->get() as $course) {
                        $submission->addCourse($course);
                    }

                    Notification::make()->success()->title('Courses added')->send();
                })),
            Action::make('submitList')
                ->label('Submit for approval')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->requiresConfirmation()
                ->modalDescription('Your school\'s Admin will review the whole list. You cannot change it while it is waiting for approval.')
                ->action(fn () => $this->attempt(function () use ($submission): void {
                    $submission->submit();

                    Notification::make()->success()->title('Course list submitted')->send();
                })),
        ];
    }

    /**
     * Download of the student's approved courses. Built only from the
     * signed-in student's own list for the current session, and only once
     * that list is approved - nothing from the request picks whose it is.
     */
    protected function printAction(): Action
    {
        return Action::make('printApprovedCourses')
            ->label('Print approved courses')
            ->icon(Heroicon::OutlinedPrinter)
            ->action(function () {
                $submission = $this->getSubmission();

                if ($submission?->status !== CourseRegistrationSubmission::APPROVED) {
                    Notification::make()->warning()->title('Your course registration has not been approved yet.')->send();

                    return null;
                }

                $pdf = app(GenerateApprovedCoursesPdf::class)->handle($submission);

                return response()->streamDownload(
                    fn () => print $pdf->output(),
                    GenerateApprovedCoursesPdf::fileName($submission),
                    ['Content-Type' => 'application/pdf'],
                );
            });
    }

    public function removeRegistration(int $registrationId): void
    {
        $submission = $this->getSubmission();

        $this->attempt(function () use ($submission, $registrationId): void {
            $submission->removeCourse($submission->registrations()->findOrFail($registrationId));

            Notification::make()->success()->title('Course removed')->send();
        });
    }

    protected function levelLabel(Course $course): string
    {
        return $this->getLevelNames()[$course->level_code] ?? (string) $course->level_code;
    }

    protected function attempt(callable $callback): void
    {
        try {
            $callback();
        } catch (DomainException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
        }
    }
}
