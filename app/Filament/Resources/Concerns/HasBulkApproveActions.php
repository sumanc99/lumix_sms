<?php

namespace App\Filament\Resources\Concerns;

use App\Models\AcademicSession;
use App\Models\CourseRegistrationSubmission;
use App\Policies\CourseRegistrationSubmissionPolicy;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Bulk-approves every submitted (awaiting review) course list across a
 * whole department or a whole faculty, in one click - for the
 * CourseRegistrationSubmissions resource's drill-down pages (Admin and
 * Staff: SelectLevel has $this->department(), SelectDepartment has
 * $this->faculty()). Only ever touches pending registrations on lists that
 * have actually been submitted; drafts and rejected lists are left alone,
 * same as the single-student review page.
 */
trait HasBulkApproveActions
{
    protected function bulkApproveDepartmentAction(): Action
    {
        return Action::make('bulkApproveDepartment')
            ->label('Bulk approve department')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->authorize(fn (): bool => app(CourseRegistrationSubmissionPolicy::class)->bulkApprove(auth()->user(), $this->department()))
            ->requiresConfirmation()
            ->modalDescription('Approves every pending course on a submitted list, for every level of this department. A list with nothing left pending is marked approved outright; one still missing a course stays awaiting approval.')
            ->action(function (): void {
                $department = $this->department();
                $session = AcademicSession::currentFor($department->school_id);

                if (! $session) {
                    Notification::make()->warning()->title('No current academic session')->body('Mark a session as current first.')->send();

                    return;
                }

                $result = CourseRegistrationSubmission::bulkApprove(auth()->user(), $department, null, $session);

                Notification::make()->success()
                    ->title($result['students'] > 0
                        ? "{$result['registrations']} course(s) approved for {$result['students']} student(s)"
                        : 'Nothing was waiting for approval')
                    ->send();
            });
    }

    protected function bulkApproveFacultyAction(): Action
    {
        return Action::make('bulkApproveFaculty')
            ->label('Bulk approve faculty')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->authorize(fn (): bool => app(CourseRegistrationSubmissionPolicy::class)->bulkApproveFaculty(auth()->user(), $this->faculty()))
            ->requiresConfirmation()
            ->modalDescription('Approves every pending course on a submitted list, for every department and level of this faculty. A list with nothing left pending is marked approved outright; one still missing a course stays awaiting approval.')
            ->action(function (): void {
                $faculty = $this->faculty();
                $session = AcademicSession::currentFor($faculty->school_id);

                if (! $session) {
                    Notification::make()->warning()->title('No current academic session')->body('Mark a session as current first.')->send();

                    return;
                }

                $result = CourseRegistrationSubmission::bulkApproveForFaculty(auth()->user(), $faculty, $session);

                Notification::make()->success()
                    ->title($result['students'] > 0
                        ? "{$result['registrations']} course(s) approved for {$result['students']} student(s)"
                        : 'Nothing was waiting for approval')
                    ->send();
            });
    }
}
