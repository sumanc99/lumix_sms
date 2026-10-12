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
 * their own department's and faculty's electives at their current level.
 * "Load my core courses", "Add courses" and "Submit for approval" each act
 * on both semesters in one click - whichever are still editable - rather
 * than being duplicated per semester, since a student thinks of this as one
 * registration for the year, not two separate ones.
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
     * The sessions (of getSessions()) whose submission can still be changed
     * - a draft or a rejected one, never one already submitted or approved.
     *
     * @return Collection<int, AcademicSession>
     */
    public function getEditableSessions(): Collection
    {
        return $this->getSessions()->filter(fn (AcademicSession $session) => $this->getSubmissionFor($session)->isEditable());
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

    /**
     * Loads core courses into every editable session at once (both
     * semesters, if both are still editable), in one click.
     */
    protected function loadCoreCoursesAction(): Action
    {
        return Action::make('loadCoreCourses')
            ->label('Load my core courses')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->visible(fn (): bool => $this->getEditableSessions()->isNotEmpty())
            ->action(function (): void {
                $this->attempt(function (): void {
                    $added = $this->getEditableSessions()
                        ->sum(fn (AcademicSession $session) => $this->getSubmissionFor($session)->allocateCoreCourses());

                    Notification::make()->success()->title($added > 0 ? "{$added} core course(s) added" : 'Your core courses are already on your list')->send();
                });
            });
    }

    /**
     * One combined elective picker for every editable session - a course
     * tied to one semester is added to that semester's list, a course open
     * to either is added to the first editable session.
     */
    protected function addCoursesAction(): Action
    {
        return Action::make('addCourses')
            ->label('Add courses')
            ->icon(Heroicon::OutlinedPlus)
            ->visible(fn (): bool => $this->getEditableSessions()->isNotEmpty())
            ->schema(fn (): array => [
                Select::make('courses')
                    ->label('Courses')
                    ->multiple()
                    ->searchable()
                    ->required()
                    ->options(fn (): array => $this->electiveOptions())
                    ->helperText('Department and faculty electives open to you at your current level.'),
            ])
            ->action(function (array $data): void {
                $this->attempt(function () use ($data): void {
                    $added = 0;

                    foreach (Course::query()->whereKey($data['courses'])->get() as $course) {
                        $session = $this->sessionForCourse($course);

                        if (! $session) {
                            continue;
                        }

                        $this->getSubmissionFor($session)->addCourse($course);
                        $added++;
                    }

                    Notification::make()->success()->title($added === 1 ? 'Course added' : "{$added} courses added")->send();
                });
            });
    }

    /**
     * Submits every editable session that actually has courses on it, in
     * one click - skipping (not failing on) an editable session with
     * nothing added yet.
     */
    protected function submitListAction(): Action
    {
        return Action::make('submitList')
            ->label('Submit for approval')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->visible(fn (): bool => $this->getEditableSessions()->contains(fn (AcademicSession $session) => $this->getSubmissionFor($session)->registrations()->exists()))
            ->requiresConfirmation()
            ->modalDescription('Your school\'s Admin will review the whole list. You cannot change it while it is waiting for approval.')
            ->action(function (): void {
                $this->attempt(function (): void {
                    $submitted = 0;

                    foreach ($this->getEditableSessions() as $session) {
                        $submission = $this->getSubmissionFor($session);

                        if ($submission->registrations()->exists()) {
                            $submission->submit();
                            $submitted++;
                        }
                    }

                    Notification::make()->success()->title($submitted > 1 ? 'Both semesters submitted' : 'Course list submitted')->send();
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

    /**
     * Which editable session a selected course belongs to: the one whose
     * semester matches it, or the first editable one if it's open to either
     * semester (semester is null).
     */
    protected function sessionForCourse(Course $course): ?AcademicSession
    {
        $editable = $this->getEditableSessions();

        if ($course->semester) {
            return $editable->first(fn (AcademicSession $session) => $session->semester === $course->semester);
        }

        return $editable->first();
    }

    /**
     * The "Add courses" modal's own, narrower options, combined across every
     * editable session: electives only - this department's own, or a
     * faculty elective open to it - at the student's current level. No
     * carryovers and no other department's core courses, unlike
     * eligibleCourses()'s broader set. Uses array union (not collapse/merge)
     * so integer course-id keys from different sessions are never
     * renumbered.
     *
     * @return array<int, string>
     */
    protected function electiveOptions(): array
    {
        $options = [];

        foreach ($this->getEditableSessions() as $session) {
            $options += $this->electiveOptionsFor($session);
        }

        return $options;
    }

    /**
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
