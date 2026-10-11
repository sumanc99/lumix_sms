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
use Illuminate\Support\Facades\DB;

/**
 * A row action, shared by the Admin's and the Staff's Students table, that
 * swaps one of a student's electives for another in the current session -
 * for when the student changes their mind after already being registered.
 * Core courses are untouched; they follow the department, not a staff pick.
 */
trait ChangesStudentElective
{
    protected static function changeElectiveAction(): Action
    {
        return Action::make('changeElective')
            ->label('Change elective')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('gray')
            ->authorize(fn (Student $record): bool => auth()->user()->can('update', $record))
            ->visible(fn (Student $record): bool => static::currentElectiveOptions($record) !== [])
            ->schema(fn (Student $record): array => [
                Select::make('remove_registration_id')
                    ->label('Current elective to remove')
                    ->options(fn (): array => static::currentElectiveOptions($record))
                    ->required(),
                Select::make('course_id')
                    ->label('New elective')
                    ->options(fn (): array => static::eligibleElectiveOptions($record))
                    ->searchable()
                    ->required(),
            ])
            ->requiresConfirmation()
            ->modalDescription('Removes the chosen elective and registers the new one instead, already approved - no self-service submission needed.')
            ->action(function (Student $record, array $data): void {
                $session = AcademicSession::currentFor(auth()->user()->school_id);
                $newCourse = Course::find($data['course_id']);

                if (! $session || ! $newCourse) {
                    Notification::make()->warning()->title('No current academic session')->body('Mark a session as current first.')->send();

                    return;
                }

                $submission = CourseRegistrationSubmission::forStudent($record, $session);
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

    /**
     * @return array<int, string>
     */
    protected static function currentElectiveOptions(Student $student): array
    {
        $session = AcademicSession::currentFor(auth()->user()->school_id);

        if (! $session) {
            return [];
        }

        return CourseRegistration::query()
            ->where('student_id', $student->id)
            ->where('academic_session_id', $session->id)
            ->whereHas('course', fn ($query) => $query->where('is_elective', true))
            ->with('course')
            ->get()
            ->mapWithKeys(fn (CourseRegistration $registration): array => [$registration->id => "{$registration->course->code} — {$registration->course->title}"])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    protected static function eligibleElectiveOptions(Student $student): array
    {
        $session = AcademicSession::currentFor(auth()->user()->school_id);

        if (! $session) {
            return [];
        }

        $submission = CourseRegistrationSubmission::forStudent($student, $session);

        return $submission->eligibleCourses()
            ->where('is_elective', true)
            ->get()
            ->mapWithKeys(fn (Course $course): array => [$course->id => "{$course->code} — {$course->title}"])
            ->all();
    }
}
