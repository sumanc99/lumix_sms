<?php

namespace App\Filament\Resources\Concerns;

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\Level;
use App\Models\ResultCompilation;
use App\Models\Student;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

/**
 * Standalone "pick a student, then manage their electives" page, shared by
 * the Admin and Staff panels - a direct sidebar item so the Admin or Exam
 * Officer doesn't have to drill through the Students table's Faculty ->
 * Department -> Level steps first. Assigns a new elective, or swaps one the
 * student already has, in either semester of the current academic year
 * (current session and its academic_year sibling, same as the student's own
 * Course Registration page) - whatever state that semester's submission is
 * in, even already approved, since a staff pick like this doesn't need the
 * student's own review step. Core courses are never touched this way; they
 * follow the department, not a staff pick.
 */
trait HasStudentElectiveManagement
{
    public ?int $studentId = null;

    public ?string $studentSearch = null;

    public ?int $filterDepartmentId = null;

    public ?string $filterProgrammeType = null;

    public ?string $filterLevel = null;

    protected static ?string $title = 'Manage Student Elective';

    protected static ?string $navigationLabel = 'Manage Student Elective';

    /**
     * The student list is never shown unfiltered (a school can have hundreds
     * of students) - type a search, or pick at least one of programme type,
     * department or level, and this narrows to a manageable list; capped at
     * 50 even then, so a broad filter still can't render a huge dropdown.
     *
     * @return array<int, string>
     */
    public function getStudentOptions(): array
    {
        if (! $this->studentSearch && ! $this->filterDepartmentId && ! $this->filterProgrammeType && ! $this->filterLevel) {
            return [];
        }

        return Student::query()
            ->where('school_id', auth()->user()->school_id)
            ->when($this->filterDepartmentId, fn ($query) => $query->where('department_id', $this->filterDepartmentId))
            ->when($this->filterProgrammeType, fn ($query) => $query->whereHas(
                'department',
                fn ($query) => $query->where('programme_type', $this->filterProgrammeType),
            ))
            ->when($this->filterLevel, fn ($query) => $query->where('level', $this->filterLevel))
            ->when($this->studentSearch, fn ($query) => $query->where(
                fn ($query) => $query
                    ->where('name', 'like', '%'.$this->studentSearch.'%')
                    ->orWhere('matric_number', 'like', '%'.$this->studentSearch.'%'),
            ))
            ->orderBy('name')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (Student $student): array => [$student->id => "{$student->matric_number} — {$student->name}"])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public function getProgrammeTypeOptions(): array
    {
        return Department::PROGRAMME_TYPES;
    }

    /**
     * Departments of this school, narrowed to the chosen programme type if
     * one is picked - so picking "Diploma" first only offers Diploma
     * departments to choose from next.
     *
     * @return array<int, string>
     */
    public function getDepartmentOptions(): array
    {
        return Department::query()
            ->where('school_id', auth()->user()->school_id)
            ->when($this->filterProgrammeType, fn ($query) => $query->where('programme_type', $this->filterProgrammeType))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public function getLevelOptions(): array
    {
        return Level::optionsForSchool(auth()->user()->school_id);
    }

    public function getSelectedStudent(): ?Student
    {
        if (! $this->studentId) {
            return null;
        }

        return Student::query()->where('school_id', auth()->user()->school_id)->find($this->studentId);
    }

    /**
     * Both semesters of the selected student's current academic year - the
     * current session, and its sibling (found via academic_year) if there
     * is one.
     *
     * @return SupportCollection<int, AcademicSession>
     */
    public function getSessions(): SupportCollection
    {
        $student = $this->getSelectedStudent();
        $current = $student ? AcademicSession::currentFor($student->school_id) : null;

        if (! $current) {
            return collect();
        }

        return collect([$current, $current->siblingSemester()])
            ->filter()
            ->sortBy('semester')
            ->values();
    }

    /**
     * Every elective the student currently has, across both semesters.
     *
     * @return Collection<int, CourseRegistration>
     */
    public function getCurrentElectives(): Collection
    {
        $student = $this->getSelectedStudent();
        $sessionIds = $this->getSessions()->pluck('id');

        if (! $student || $sessionIds->isEmpty()) {
            return new Collection;
        }

        return CourseRegistration::query()
            ->where('student_id', $student->id)
            ->whereIn('academic_session_id', $sessionIds)
            ->whereHas('course', fn ($query) => $query->where('is_elective', true))
            ->with(['course', 'academicSession'])
            ->withExists('assessmentResults')
            ->get();
    }

    /**
     * An elective with marks recorded can't be removed or swapped, since its
     * marks would be deleted with it - so it's shown, but can't be picked.
     */
    protected function electiveHasMarks(int|string|null $registrationId): bool
    {
        return (bool) $this->getCurrentElectives()->firstWhere('id', (int) $registrationId)?->assessment_results_exists;
    }

    /**
     * Which of the student's two sessions a course belongs to: the one
     * matching its own semester, or the first one if it's open to either
     * (semester is null) - same rule the student's own Course Registration
     * page uses to resolve this.
     */
    protected function sessionForCourse(Course $course): ?AcademicSession
    {
        $sessions = $this->getSessions();

        if ($course->semester) {
            return $sessions->first(fn (AcademicSession $session) => $session->semester === $course->semester);
        }

        return $sessions->first();
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->addElectiveAction(),
            $this->changeElectiveAction(),
            $this->removeElectiveAction(),
        ];
    }

    protected function addElectiveAction(): Action
    {
        return Action::make('addElective')
            ->label('Add elective')
            ->icon(Heroicon::OutlinedPlusCircle)
            ->visible(fn (): bool => $this->getSelectedStudent() !== null && $this->getSessions()->isNotEmpty())
            ->schema([
                Select::make('course_id')
                    ->label('Elective')
                    ->options(fn (): array => Course::query()
                        ->where('school_id', auth()->user()->school_id)
                        ->where('is_elective', true)
                        ->orderBy('code')
                        ->get()
                        ->mapWithKeys(fn (Course $course): array => [$course->id => "{$course->code} — {$course->title}".($course->semester ? ' ('.ucfirst($course->semester).' Semester)' : '')])
                        ->all())
                    ->searchable()
                    ->required()
                    ->helperText('Only registered if this student is actually eligible for it (level, department/faculty) - added to whichever semester the course belongs to.'),
            ])
            ->requiresConfirmation()
            ->modalDescription('Registers this student for the elective, already approved - works even if their list is already approved.')
            ->action(function (array $data): void {
                $student = $this->getSelectedStudent();
                $course = Course::find($data['course_id']);
                $session = $course ? $this->sessionForCourse($course) : null;

                if (! $session || ! $course) {
                    Notification::make()->warning()->title('No matching academic session')->body('Mark a session as current first.')->send();

                    return;
                }

                $submission = CourseRegistrationSubmission::forStudent($student, $session);

                // the course list results were compiled from stays as it was
                if ($submission->resultsCompiled()) {
                    Notification::make()->danger()->title('Results are compiled')->body(ResultCompilation::LOCKED_MESSAGE)->send();

                    return;
                }

                if (! $submission->addApprovedElective($course, auth()->user())) {
                    Notification::make()->danger()->title('Could not add that elective')->body('This student may not be eligible, or already has it.')->send();

                    return;
                }

                Notification::make()->success()->title("Added {$course->code} — {$course->title}")->send();
            });
    }

    protected function changeElectiveAction(): Action
    {
        return Action::make('changeElective')
            ->label('Change elective')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->visible(fn (): bool => $this->getCurrentElectives()->isNotEmpty())
            ->schema([
                Select::make('remove_registration_id')
                    ->label('Current elective to remove')
                    ->live()
                    ->options(fn (): array => $this->getCurrentElectives()
                        ->mapWithKeys(fn (CourseRegistration $registration): array => [
                            $registration->id => "{$registration->course->code} — {$registration->course->title}".
                                ($registration->academicSession->semester ? ' ('.ucfirst($registration->academicSession->semester).' Semester)' : '').
                                ($registration->assessment_results_exists ? ' — marks recorded' : ''),
                        ])
                        ->all())
                    ->disableOptionWhen(fn (string $value): bool => $this->electiveHasMarks($value))
                    ->required(),
                Select::make('course_id')
                    ->label('New elective')
                    ->options(function (Get $get): array {
                        $student = $this->getSelectedStudent();
                        $registration = $this->getCurrentElectives()->firstWhere('id', $get('remove_registration_id'));

                        if (! $student || ! $registration) {
                            return [];
                        }

                        return CourseRegistrationSubmission::forStudent($student, $registration->academicSession)
                            ->eligibleCourses()
                            ->where('is_elective', true)
                            ->get()
                            ->mapWithKeys(fn (Course $course): array => [$course->id => "{$course->code} — {$course->title}"])
                            ->all();
                    })
                    ->searchable()
                    ->required()
                    ->helperText('Replaces it within the same semester it was registered for.'),
            ])
            ->requiresConfirmation()
            ->modalDescription('Removes the chosen elective and registers the new one instead, already approved - works even if the list is already approved.')
            ->action(function (array $data): void {
                $student = $this->getSelectedStudent();
                $newCourse = Course::find($data['course_id']);
                $registration = $this->getCurrentElectives()->firstWhere('id', $data['remove_registration_id']);

                if (! $student || ! $registration || ! $newCourse) {
                    Notification::make()->warning()->title('Could not change elective')->send();

                    return;
                }

                if ($registration->assessment_results_exists) {
                    Notification::make()->danger()->title('Could not change elective')->body(CourseRegistration::HAS_MARKS_MESSAGE)->send();

                    return;
                }

                $submission = CourseRegistrationSubmission::forStudent($student, $registration->academicSession);

                // the course list results were compiled from stays as it was
                if ($submission->resultsCompiled()) {
                    Notification::make()->danger()->title('Results are compiled')->body(ResultCompilation::LOCKED_MESSAGE)->send();

                    return;
                }

                $changed = DB::transaction(function () use ($submission, $registration, $newCourse): bool {
                    return $submission->removeApprovedElective($registration)
                        && $submission->addApprovedElective($newCourse, auth()->user());
                });

                if (! $changed) {
                    Notification::make()->danger()->title('Could not change elective')->body('That elective may no longer be removable, or the new one is not open to this student.')->send();

                    return;
                }

                Notification::make()->success()->title("Changed to {$newCourse->code} — {$newCourse->title}")->send();
            });
    }

    /**
     * Takes the student off an elective outright, no replacement - the
     * counterpart to addElectiveAction(), for when they simply shouldn't be
     * on it any more.
     */
    protected function removeElectiveAction(): Action
    {
        return Action::make('removeElective')
            ->label('Remove elective')
            ->icon(Heroicon::OutlinedMinusCircle)
            ->color('danger')
            ->visible(fn (): bool => $this->getCurrentElectives()->isNotEmpty())
            ->schema([
                Select::make('remove_registration_id')
                    ->label('Elective to remove')
                    ->options(fn (): array => $this->getCurrentElectives()
                        ->mapWithKeys(fn (CourseRegistration $registration): array => [
                            $registration->id => "{$registration->course->code} — {$registration->course->title}".
                                ($registration->academicSession->semester ? ' ('.ucfirst($registration->academicSession->semester).' Semester)' : '').
                                ($registration->assessment_results_exists ? ' — marks recorded' : ''),
                        ])
                        ->all())
                    ->disableOptionWhen(fn (string $value): bool => $this->electiveHasMarks($value))
                    ->required(),
            ])
            ->requiresConfirmation()
            ->modalDescription('Removes this elective from the student\'s list - works even if the list is already approved. They are not registered for anything else in its place.')
            ->action(function (array $data): void {
                $student = $this->getSelectedStudent();
                $registration = $this->getCurrentElectives()->firstWhere('id', $data['remove_registration_id']);

                if (! $student || ! $registration) {
                    Notification::make()->warning()->title('Could not remove elective')->send();

                    return;
                }

                if ($registration->assessment_results_exists) {
                    Notification::make()->danger()->title('Could not remove that elective')->body(CourseRegistration::HAS_MARKS_MESSAGE)->send();

                    return;
                }

                $submission = CourseRegistrationSubmission::forStudent($student, $registration->academicSession);

                // the course list results were compiled from stays as it was
                if ($submission->resultsCompiled()) {
                    Notification::make()->danger()->title('Results are compiled')->body(ResultCompilation::LOCKED_MESSAGE)->send();

                    return;
                }
                $course = $registration->course;

                if (! $submission->removeApprovedElective($registration)) {
                    Notification::make()->danger()->title('Could not remove that elective')->send();

                    return;
                }

                Notification::make()->success()->title("Removed {$course->code} — {$course->title}")->send();
            });
    }
}
