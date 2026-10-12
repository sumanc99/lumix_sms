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
 * whole department, in one click - for the CourseRegistrationSubmissions
 * resource's drill-down pages (Admin and Staff: SelectLevel has
 * $this->department()). Covers both semesters of the current academic
 * year (the current session and its academic_year sibling, same as the
 * student's own Course Registration page), not just the current session,
 * so a department's second-semester lists don't need a separate run. Only
 * ever touches pending registrations on lists that have actually been
 * submitted; drafts and rejected lists are left alone, same as the
 * single-student review page.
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
            ->modalDescription('Approves every pending course on a submitted list, for every level of this department, in both semesters of the current academic year. A list with nothing left pending is marked approved outright; one still missing a course stays awaiting approval.')
            ->action(function (): void {
                $department = $this->department();
                $current = AcademicSession::currentFor($department->school_id);

                if (! $current) {
                    Notification::make()->warning()->title('No current academic session')->body('Mark a session as current first.')->send();

                    return;
                }

                $totals = ['registrations' => 0, 'students' => 0, 'completed' => 0];

                foreach (array_filter([$current, $current->siblingSemester()]) as $session) {
                    foreach (CourseRegistrationSubmission::bulkApprove(auth()->user(), $department, null, $session) as $key => $value) {
                        $totals[$key] += $value;
                    }
                }

                Notification::make()->success()
                    ->title($totals['students'] > 0
                        ? "{$totals['registrations']} course(s) approved for {$totals['students']} student(s)"
                        : 'Nothing was waiting for approval')
                    ->send();
            });
    }
}
