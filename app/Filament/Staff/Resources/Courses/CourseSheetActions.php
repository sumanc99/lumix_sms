<?php

namespace App\Filament\Staff\Resources\Courses;

use App\Actions\BuildCourseSheet;
use App\Actions\GenerateCourseSheetPdf;
use App\Actions\GenerateCourseSheetXlsx;
use App\Actions\GenerateMarksSheetXlsx;
use App\Actions\ImportAssessmentMarks;
use App\Actions\InvalidMarksSheet;
use App\Models\AcademicSession;
use App\Models\Assessment;
use App\Models\Course;
use Closure;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The attendance and CA sheet actions for a course, as PDF (for printing)
 * and Excel (to fill in digitally). Shown to the Admin or Exam Officer of
 * the course's school, and authorised again on the server when run.
 * Everything is generated in the request; the students always come from the
 * course's approved registrations for the current session.
 */
class CourseSheetActions
{
    /**
     * @param  Closure(): Course|null  $pageCourse  the course when used outside a table row (e.g. on the view page)
     */
    public static function group(?Closure $pageCourse = null): ActionGroup
    {
        return ActionGroup::make([
            self::make('printAttendanceSheet', 'Print Attendance Sheet', Heroicon::OutlinedPrinter, 'attendance', 'pdf', $pageCourse),
            self::make('exportAttendanceExcel', 'Export Attendance to Excel', Heroicon::OutlinedTableCells, 'attendance', 'xlsx', $pageCourse),
            self::make('printCaSheet', 'Print CA Sheet', Heroicon::OutlinedPrinter, 'ca', 'pdf', $pageCourse),
            self::exportMarks('exportCaExcel', 'Export CA to Excel', Assessment::TYPE_TEST, $pageCourse),
            self::uploadMarks('uploadCaMarks', 'Upload CA Marks', Assessment::TYPE_TEST, $pageCourse),
            self::exportMarks('exportExamExcel', 'Export Exam Marks to Excel', Assessment::TYPE_EXAM, $pageCourse),
            self::uploadMarks('uploadExamMarks', 'Upload Exam Marks', Assessment::TYPE_EXAM, $pageCourse),
        ])
            ->label('Sheets')
            ->icon(Heroicon::OutlinedDocumentText)
            ->button()
            ->color('gray');
    }

    protected static function make(string $name, string $label, Heroicon $icon, string $kind, string $format, ?Closure $pageCourse): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->visible(fn (?Course $record = null): bool => auth()->user()->can('generateSheets', $record ?? $pageCourse()))
            ->schema($kind === 'attendance'
                ? [
                    TextInput::make('dates')
                        ->label('Number of attendance columns')
                        ->numeric()->integer()->minValue(1)->maxValue(20)->default(12)->required()
                        ->helperText('One column per class meeting; write the date above each one.'),
                ]
                : [
                    TextInput::make('assessments')
                        ->label('Number of CA columns')
                        ->numeric()->integer()->minValue(1)->maxValue(6)->default(2)->required(),
                    TextInput::make('max_score')
                        ->label('Maximum score for each CA (optional)')
                        ->numeric()->integer()->minValue(1)->maxValue(100),
                ])
            ->action(fn (array $data, ?Course $record = null) => self::download($kind, $format, $record ?? $pageCourse(), $data));
    }

    /**
     * Downloads the marks sheet (one column per assessment, marks pre-filled)
     * for the Admin or Exam Officer to fill in and upload - both own every
     * kind of marks entry now.
     */
    protected static function exportMarks(string $name, string $label, string $type, ?Closure $pageCourse): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon(Heroicon::OutlinedTableCells)
            ->visible(fn (?Course $record = null): bool => auth()->user()->can('recordResults', [$record ?? $pageCourse(), $type]))
            ->action(function (?Course $record = null) use ($pageCourse, $type) {
                $course = $record ?? $pageCourse();

                try {
                    $path = app(GenerateMarksSheetXlsx::class)->handle($course, auth()->user(), $type);
                } catch (DomainException $exception) {
                    Notification::make()->warning()->title($exception->getMessage())->send();

                    return null;
                }

                $session = AcademicSession::currentFor($course->school_id);

                return response()->streamDownload(
                    function () use ($path): void {
                        readfile($path);
                        @unlink($path);
                    },
                    str(($type === Assessment::TYPE_TEST ? 'ca-marks' : 'exam-marks')." {$course->code} {$session->name}")->slug()->append('.xlsx')->toString(),
                    ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
                );
            });
    }

    /**
     * Uploads a filled-in marks sheet. It is validated first; a single bad row
     * rejects the whole file and nothing is imported.
     */
    protected static function uploadMarks(string $name, string $label, string $type, ?Closure $pageCourse): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->visible(fn (?Course $record = null): bool => auth()->user()->can('recordResults', [$record ?? $pageCourse(), $type]))
            ->modalDescription('Upload the marks sheet you downloaded, with the marks filled in. It is checked first: if anything is wrong, nothing is imported. Blank cells leave existing marks unchanged, and marks you upload replace earlier ones until the assessment is finalized.')
            ->modalSubmitActionLabel('Check and import')
            ->schema([
                FileUpload::make('file')
                    ->label('Completed marks sheet (.xlsx)')
                    ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                    ->disk('local')
                    ->directory('marks-imports')
                    ->visibility('private')
                    ->maxSize(5120)
                    ->required(),
            ])
            ->action(function (array $data, ?Course $record = null) use ($pageCourse, $type): void {
                $course = $record ?? $pageCourse();
                $path = Storage::disk('local')->path($data['file']);

                try {
                    $result = app(ImportAssessmentMarks::class)->handle($course, auth()->user(), $type, $path, basename($data['file']));
                } catch (InvalidMarksSheet $exception) {
                    $shown = array_slice($exception->errors, 0, 8);
                    $more = count($exception->errors) - count($shown);

                    Notification::make()->danger()->persistent()
                        ->title('The sheet was not imported')
                        ->body('Nothing was changed. Fix these and upload again: '.implode(' • ', $shown).($more > 0 ? " • and {$more} more." : ''))
                        ->send();

                    return;
                } catch (DomainException $exception) {
                    // e.g. an assessment was finalized between the check and the save
                    Notification::make()->danger()->persistent()
                        ->title('The sheet was not imported')
                        ->body('Nothing was changed. '.$exception->getMessage())
                        ->send();

                    return;
                } finally {
                    Storage::disk('local')->delete($data['file']);
                }

                Notification::make()->success()
                    ->title("{$result['imported']} mark(s) imported")
                    ->body("{$result['changed']} new or changed. The upload is recorded in the audit trail.")
                    ->send();
            });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected static function download(string $kind, string $format, Course $course, array $data): ?StreamedResponse
    {
        $user = auth()->user();

        abort_unless($user->can('generateSheets', $course), 403);

        try {
            $sheet = app(BuildCourseSheet::class)->handle($course, $user);
        } catch (DomainException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return null;
        }

        if ($sheet['students']->isEmpty()) {
            Notification::make()->warning()->title('No approved students are registered for this course yet.')->send();

            return null;
        }

        $label = $kind === 'attendance' ? 'attendance-sheet' : 'ca-sheet';
        $maxScore = filled($data['max_score'] ?? null) ? (int) $data['max_score'] : null;

        if ($format === 'pdf') {
            $pdf = $kind === 'attendance'
                ? app(GenerateCourseSheetPdf::class)->attendance($sheet, (int) $data['dates'])
                : app(GenerateCourseSheetPdf::class)->ca($sheet, (int) $data['assessments'], $maxScore);

            return response()->streamDownload(
                fn () => print $pdf->output(),
                BuildCourseSheet::fileName($label, $sheet, 'pdf'),
                ['Content-Type' => 'application/pdf'],
            );
        }

        $path = $kind === 'attendance'
            ? app(GenerateCourseSheetXlsx::class)->attendance($sheet, (int) $data['dates'])
            : app(GenerateCourseSheetXlsx::class)->ca($sheet, (int) $data['assessments'], $maxScore);

        return response()->streamDownload(
            function () use ($path): void {
                readfile($path);
                @unlink($path);
            },
            BuildCourseSheet::fileName($label, $sheet, 'xlsx'),
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }
}
