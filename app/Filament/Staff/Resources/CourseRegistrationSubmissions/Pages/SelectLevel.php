<?php

namespace App\Filament\Staff\Resources\CourseRegistrationSubmissions\Pages;

use App\Filament\Resources\Concerns\DrillDown\LevelStepPage;
use App\Filament\Resources\Concerns\HasBulkApproveActions;
use App\Filament\Staff\Resources\CourseRegistrationSubmissions\CourseRegistrationSubmissionResource;
use App\Models\AcademicSession;
use App\Models\CourseRegistrationSubmission;
use App\Policies\CourseRegistrationSubmissionPolicy;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

class SelectLevel extends LevelStepPage
{
    use HasBulkApproveActions;

    protected static string $resource = CourseRegistrationSubmissionResource::class;

    /**
     * Mirrors the Admin's own "Allocate & approve courses" button on the
     * Departments table - the Exam Officer has no Departments screen, so
     * it's offered here instead, already scoped to this one department.
     */
    protected function getHeaderActions(): array
    {
        return [
            ...parent::getHeaderActions(),
            $this->bulkApproveDepartmentAction(),
            Action::make('allocateAndApprove')
                ->label('Allocate & approve courses')
                // Department's own policy owns 'view'/'update' etc. for the Department
                // model itself; this ability is CourseRegistrationSubmissionPolicy's, so
                // it's called directly rather than through can(), which would resolve
                // to DepartmentPolicy by the argument's model class instead.
                ->authorize(fn (): bool => app(CourseRegistrationSubmissionPolicy::class)->bulkApprove(auth()->user(), $this->department()))
                ->requiresConfirmation()
                ->modalDescription('Registers every student of this department for their department\'s core courses at their level, in both semesters of the current academic year - already approved, no separate review step. Electives are not included on a new list; students choose those themselves. Safe to run again after adding a core course: already-approved students get the new course too. A student whose list is already submitted and awaiting review has that whole list approved outright instead.')
                ->action(function (): void {
                    $department = $this->department();
                    $current = AcademicSession::currentFor($department->school_id);

                    if (! $current) {
                        Notification::make()->warning()->title('No current academic session')->body('Mark a session as current first.')->send();

                        return;
                    }

                    $totals = ['students' => 0, 'courses' => 0];

                    foreach (array_filter([$current, $current->siblingSemester()]) as $session) {
                        foreach (CourseRegistrationSubmission::allocateAndApproveForDepartment($department, $session, auth()->user()) as $key => $value) {
                            $totals[$key] += $value;
                        }
                    }

                    Notification::make()->success()
                        ->title("{$totals['courses']} course(s) allocated and approved for {$totals['students']} student(s)")
                        ->send();
                }),
        ];
    }
}
