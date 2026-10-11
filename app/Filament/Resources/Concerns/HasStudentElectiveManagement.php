<?php

namespace App\Filament\Resources\Concerns;

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\CourseRegistrationSubmission;
use App\Models\Student;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Standalone "pick a student, then manage their electives" page, shared by
 * the Admin and Staff panels - a direct sidebar item so the Admin or Exam
 * Officer doesn't have to drill through the Students table's Faculty ->
 * Department -> Level steps first. Assigns a new elective, or swaps one the
 * student already has, whatever state their submission is in - even already
 * approved, since a staff pick like this doesn't need the student's own
 * review step. Core courses are never touched this way; they follow the
 * department, not a staff pick.
 */
trait HasStudentElectiveManagement
{
    public ?int $studentId = null;

    protected static ?string $title = 'Manage Student Elective';

    protected static ?string $navigationLabel = 'Manage Student Elective';

    /**
     * @return array<int, string>
     */
    public function getStudentOptions(): array
    {
        return Student::query()
            ->where('school_id', auth()->user()->school_id)
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Student $student): array => [$student->id => "{$student->matric_number} — {$student->name}"])
            ->all();
    }

    public function getSelectedStudent(): ?Student
    {
        if (! $this->studentId) {
            return null;
        }

        return Student::query()->where('school_id', auth()->user()->school_id)->find($this->studentId);
    }

    public function getCurrentSession(): ?AcademicSession
    {
        $student = $this->getSelectedStudent();

        return $student ? AcademicSession::currentFor($student->school_id) : null;
    }

    /**
     * @return Collection<int, CourseRegistration>
     */
    public function getCurrentElectives(): Collection
    {
        $student = $this->getSelectedStudent();
        $session = $this->getCurrentSession();

        if (! $student || ! $session) {
            return new Collection;
        }

        return CourseRegistration::query()
            ->where('student_id', $student->id)
            ->where('academic_session_id', $session->id)
            ->whereHas('course', fn ($query) => $query->where('is_elective', true))
            ->with('course')
            ->get();
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->addElectiveAction(),
            $this->changeElectiveAction(),
        ];
    }

    protected function addElectiveAction(): Action
    {
        return Action::make('addElective')
            ->label('Add elective')
            ->icon(Heroicon::OutlinedPlusCircle)
            ->visible(fn (): bool => $this->getSelectedStudent() !== null)
            ->schema([
                Select::make('course_id')
                    ->label('Elective')
                    ->options(fn (): array => Course::query()
                        ->where('school_id', auth()->user()->school_id)
                        ->where('is_elective', true)
                        ->orderBy('code')
                        ->get()
                        ->mapWithKeys(fn (Course $course): array => [$course->id => "{$course->code} — {$course->title}"])
                        ->all())
                    ->searchable()
                    ->required()
                    ->helperText('Only registered if this student is actually eligible for it (level, department/faculty).'),
            ])
            ->requiresConfirmation()
            ->modalDescription('Registers this student for the elective, already approved - works even if their list is already approved.')
            ->action(function (array $data): void {
                $student = $this->getSelectedStudent();
                $session = $this->getCurrentSession();
                $course = Course::find($data['course_id']);

                if (! $session || ! $course) {
                    Notification::make()->warning()->title('No current academic session')->body('Mark a session as current first.')->send();

                    return;
                }

                $submission = CourseRegistrationSubmission::forStudent($student, $session);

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
                    ->options(fn (): array => $this->getCurrentElectives()
                        ->mapWithKeys(fn (CourseRegistration $registration): array => [$registration->id => "{$registration->course->code} — {$registration->course->title}"])
                        ->all())
                    ->required(),
                Select::make('course_id')
                    ->label('New elective')
                    ->options(function (): array {
                        $student = $this->getSelectedStudent();
                        $session = $this->getCurrentSession();

                        if (! $student || ! $session) {
                            return [];
                        }

                        return CourseRegistrationSubmission::forStudent($student, $session)
                            ->eligibleCourses()
                            ->where('is_elective', true)
                            ->get()
                            ->mapWithKeys(fn (Course $course): array => [$course->id => "{$course->code} — {$course->title}"])
                            ->all();
                    })
                    ->searchable()
                    ->required(),
            ])
            ->requiresConfirmation()
            ->modalDescription('Removes the chosen elective and registers the new one instead, already approved - works even if the list is already approved.')
            ->action(function (array $data): void {
                $student = $this->getSelectedStudent();
                $session = $this->getCurrentSession();
                $newCourse = Course::find($data['course_id']);

                if (! $student || ! $session || ! $newCourse) {
                    Notification::make()->warning()->title('No current academic session')->body('Mark a session as current first.')->send();

                    return;
                }

                $submission = CourseRegistrationSubmission::forStudent($student, $session);
                $registration = $submission->registrations()->whereKey($data['remove_registration_id'])->first();

                $changed = $registration && DB::transaction(function () use ($submission, $registration, $newCourse): bool {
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
}
