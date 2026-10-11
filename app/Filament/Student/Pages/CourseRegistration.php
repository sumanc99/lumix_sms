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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The student's course list for the current academic year: one section per
 * semester (First, and Second if the current session has one linked to it by
 * academic_year). Core courses come from the department; the student adds
 * their own department's and faculty's electives at their current level,
 * then submits each semester's list to the Admin for approval independently.
 */
class CourseRegistration extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Course Registration';

    protected string $view = 'filament.student.pages.course-registration';

    public function getStudent(): Student
    {
        return Filament::auth()->user();
    }

    public function getCurrentSession(): ?AcademicSession
    {
        return AcademicSession::currentFor($this->getStudent()->school_id);
    }

    /**
     * The sessions to show, First Semester before Second - just the current
     * one if it has no sibling linked by academic_year.
     *
     * @return Collection<int, AcademicSession>
     */
    public function getSessions(): Collection
    {
        $current = $this->getCurrentSession();

        if (! $current) {
            return collect();
        }

        return collect([$current, $current->siblingSemester()])
            ->filter()
            ->sortBy('semester')
            ->values();
    }

    public function getSubmissionFor(AcademicSession $session): CourseRegistrationSubmission
    {
        return CourseRegistrationSubmission::forStudent($this->getStudent(), $session);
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
        return [$this->printAction()];
    }

    protected function loadCoreCoursesAction(): Action
    {
        return Action::make('loadCoreCourses')
            ->label('Load my core courses')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->action(function (array $arguments): void {
                $submission = $this->getSubmissionFor($this->sessionFromArguments($arguments));

                $this->attempt(function () use ($submission): void {
                    $added = $submission->allocateCoreCourses();

                    Notification::make()->success()->title($added > 0 ? "{$added} core course(s) added" : 'Your core courses are already on your list')->send();
                });
            });
    }

    protected function addCoursesAction(): Action
    {
        return Action::make('addCourses')
            ->label('Add courses')
            ->icon(Heroicon::OutlinedPlus)
            ->schema(fn (array $arguments): array => [
                Select::make('courses')
                    ->label('Courses')
                    ->multiple()
                    ->searchable()
                    ->required()
                    ->options(fn (): array => $this->electiveOptionsFor($this->sessionFromArguments($arguments)))
                    ->helperText('Department and faculty electives open to you at your current level.'),
            ])
            ->action(function (array $data, array $arguments): void {
                $submission = $this->getSubmissionFor($this->sessionFromArguments($arguments));

                $this->attempt(function () use ($submission, $data): void {
                    foreach (Course::query()->whereKey($data['courses'])->get() as $course) {
                        $submission->addCourse($course);
                    }

                    Notification::make()->success()->title('Courses added')->send();
                });
            });
    }

    protected function submitListAction(): Action
    {
        return Action::make('submitList')
            ->label('Submit for approval')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->requiresConfirmation()
            ->modalDescription('Your school\'s Admin will review the whole list. You cannot change it while it is waiting for approval.')
            ->action(function (array $arguments): void {
                $submission = $this->getSubmissionFor($this->sessionFromArguments($arguments));

                $this->attempt(function () use ($submission): void {
                    $submission->submit();

                    Notification::make()->success()->title('Course list submitted')->send();
                });
            });
    }

    /**
     * Download of the student's approved courses for the whole academic
     * year (both semesters, whichever are approved so far). Built only from
     * the signed-in student's own lists - nothing from the request picks
     * whose it is.
     */
    protected function printAction(): Action
    {
        return Action::make('printApprovedCourses')
            ->label('Print approved courses')
            ->icon(Heroicon::OutlinedPrinter)
            ->visible(fn (): bool => $this->getSessions()->contains(fn (AcademicSession $session) => $this->getSubmissionFor($session)->status === CourseRegistrationSubmission::APPROVED))
            ->action(function () {
                $session = $this->getCurrentSession();

                if (! $session) {
                    return null;
                }

                $student = $this->getStudent();
                $pdf = app(GenerateApprovedCoursesPdf::class)->handle($student, $session);

                return response()->streamDownload(
                    fn () => print $pdf->output(),
                    GenerateApprovedCoursesPdf::fileName($student, $session),
                    ['Content-Type' => 'application/pdf'],
                );
            });
    }

    public function removeRegistration(int $registrationId): void
    {
        $session = $this->getSessions()->first(fn (AcademicSession $session) => $this->getSubmissionFor($session)
            ->registrations()->whereKey($registrationId)->exists());

        if (! $session) {
            return;
        }

        $submission = $this->getSubmissionFor($session);

        $this->attempt(function () use ($submission, $registrationId): void {
            $submission->removeCourse($submission->registrations()->findOrFail($registrationId));

            Notification::make()->success()->title('Course removed')->send();
        });
    }

    protected function sessionFromArguments(array $arguments): AcademicSession
    {
        return $this->getSessions()->firstWhere('id', $arguments['sessionId']);
    }

    /**
     * The "Add courses" modal's own, narrower options: electives only - this
     * department's own, or a faculty elective open to it - at the student's
     * current level, for this semester. No carryovers and no other
     * department's core courses, unlike eligibleCourses()'s broader set.
     *
     * @return array<int, string>
     */
    protected function electiveOptionsFor(AcademicSession $session): array
    {
        $student = $this->getStudent();
        $submission = $this->getSubmissionFor($session);

        return Course::query()
            ->where('school_id', $student->school_id)
            ->where('level_code', $student->level)
            ->where('is_elective', true)
            ->where(fn (Builder $query) => $query
                ->where('department_id', $student->department_id)
                ->orWhereHas('eligibleDepartments', fn (Builder $eligible) => $eligible->where('departments.id', $student->department_id)))
            ->where(fn (Builder $query) => $query->whereNull('semester')->orWhere('semester', $session->semester))
            ->whereNotIn('id', $submission->registrations()->select('course_id'))
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (Course $course): array => [$course->id => "{$course->code} — {$course->title}"])
            ->all();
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
