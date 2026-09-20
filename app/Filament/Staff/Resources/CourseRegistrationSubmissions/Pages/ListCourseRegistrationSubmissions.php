<?php

namespace App\Filament\Staff\Resources\CourseRegistrationSubmissions\Pages;

use App\Filament\Resources\Concerns\DrillDown\DrillDownSource;
use App\Filament\Resources\Concerns\DrillDown\IsDrillDownLeaf;
use App\Filament\Staff\Resources\CourseRegistrationSubmissions\CourseRegistrationSubmissionResource;
use App\Models\AcademicSession;
use App\Models\CourseRegistration;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Students step of Department -> Level -> Students -> Course registration,
 * with the HOD's "Approve all pending" action for the level.
 *
 * The approval only ever covers the current session, the HOD's own
 * department and this level, and only lists that were actually submitted.
 */
class ListCourseRegistrationSubmissions extends ListRecords
{
    use IsDrillDownLeaf;

    protected static string $resource = CourseRegistrationSubmissionResource::class;

    protected function getHeaderActions(): array
    {
        // Students without a level are not grouped into a level, so there is nothing to bulk approve.
        if ($this->levelCode === DrillDownSource::NO_LEVEL) {
            return [];
        }

        $canBulkApprove = fn (): bool => auth()->user()->can('bulkApprove', [CourseRegistrationSubmission::class, $this->getDepartment()]);

        return [
            Action::make('approveAll')
                ->label('Approve all pending')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible($canBulkApprove)
                ->requiresConfirmation()
                ->modalHeading('Approve all pending registrations?')
                ->modalDescription(fn (): string => $this->confirmationText())
                ->modalSubmitActionLabel('Approve all')
                ->action(fn () => $this->approve()),
        ];
    }

    /**
     * Runs the approval after authorising it again on the server: the
     * department is resolved inside the user's school and must be the HOD's own.
     */
    protected function approve(): void
    {
        $department = $this->authorizedDepartment();
        $session = AcademicSession::currentFor($department->school_id);

        if (! $session) {
            Notification::make()->warning()->title('No current academic session')->body('Ask your school admin to mark a session as current.')->send();

            return;
        }

        $result = CourseRegistrationSubmission::bulkApprove(auth()->user(), $department, $this->levelCode, $session);

        if ($result['registrations'] === 0) {
            Notification::make()->warning()->title('Nothing to approve')->body('There were no pending registrations for this selection.')->send();

            return;
        }

        Notification::make()->success()
            ->title("{$result['registrations']} course registration(s) approved")
            ->body("For {$result['students']} student(s). {$result['completed']} course list(s) are now fully approved.")
            ->send();
    }

    protected function getDepartment(): Department
    {
        return static::drillDownSource()->resolveDepartment($this->departmentId);
    }

    protected function authorizedDepartment(): Department
    {
        $department = $this->getDepartment();

        abort_unless(auth()->user()->can('bulkApprove', [CourseRegistrationSubmission::class, $department]), 403);

        return $department;
    }

    /**
     * @return Builder<CourseRegistration>|null
     */
    protected function pendingQuery(): ?Builder
    {
        $department = $this->authorizedDepartment();
        $session = AcademicSession::currentFor($department->school_id);

        return $session ? CourseRegistrationSubmission::pendingRegistrationsFor($department, $this->levelCode, $session) : null;
    }

    /**
     * What approving everything pending is about to do, shown before the HOD confirms.
     */
    protected function confirmationText(): string
    {
        $pending = $this->pendingQuery();

        if (! $pending) {
            return 'There is no current academic session, so there is nothing to approve.';
        }

        $registrations = (clone $pending)->count();
        $students = (clone $pending)->distinct()->count('student_id');
        $level = static::drillDownSource()->levelName($this->levelCode);

        if ($registrations === 0) {
            return "There are no pending registrations to approve for {$level}.";
        }

        return "This will approve {$registrations} pending course registration(s) for {$students} student(s) in {$level}. "
            .'Lists with nothing left pending become fully approved. Drafts, rejected lists and already approved courses are not changed.';
    }
}
