<?php

namespace App\Filament\Student\Resources\Courses\Pages;

use App\Actions\GenerateApprovedCoursesPdf;
use App\Filament\Student\Resources\Courses\CourseResource;
use App\Models\AcademicSession;
use App\Models\Student;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListCourses extends ListRecords
{
    protected static string $resource = CourseResource::class;

    protected function getHeaderActions(): array
    {
        return [$this->downloadPreviousSessionAction()];
    }

    /**
     * Lets the student download a past academic year's approved courses -
     * this list only ever shows the current year, so a past one has no
     * other way to be reached.
     */
    protected function downloadPreviousSessionAction(): Action
    {
        return Action::make('downloadPreviousSession')
            ->label('Download a previous session')
            ->icon(Heroicon::OutlinedArchiveBoxArrowDown)
            ->visible(fn (): bool => $this->previousAcademicYearOptions() !== [])
            ->schema([
                Select::make('sessionId')
                    ->label('Academic year')
                    ->options(fn (): array => $this->previousAcademicYearOptions())
                    ->required(),
            ])
            ->action(function (array $data) {
                $student = $this->getStudent();
                $session = AcademicSession::query()->where('school_id', $student->school_id)->findOrFail($data['sessionId']);

                $pdf = app(GenerateApprovedCoursesPdf::class)->handle($student, $session);

                return response()->streamDownload(
                    fn () => print $pdf->output(),
                    GenerateApprovedCoursesPdf::fileName($student, $session),
                    ['Content-Type' => 'application/pdf'],
                );
            });
    }

    /**
     * One option per past academic year the student has an approved course
     * in (not the current year) - a single representative session id per
     * year is enough, since the PDF always resolves its sibling semester
     * itself.
     *
     * @return array<int, string>
     */
    protected function previousAcademicYearOptions(): array
    {
        $student = $this->getStudent();
        $currentYearIds = CourseResource::currentAcademicYearSessionIds($student);

        return AcademicSession::query()
            ->where('school_id', $student->school_id)
            ->whereHas('courseRegistrations', fn ($query) => $query
                ->where('student_id', $student->id)
                ->where('status', 'approved'))
            ->whereNotIn('id', $currentYearIds)
            ->get()
            ->unique(fn (AcademicSession $session): string => $session->academic_year ?? "session-{$session->id}")
            ->sortByDesc(fn (AcademicSession $session): string => $session->academic_year ?? $session->name)
            ->mapWithKeys(fn (AcademicSession $session): array => [$session->id => $session->academic_year ?? $session->name])
            ->all();
    }

    protected function getStudent(): Student
    {
        return Filament::auth()->user();
    }
}
