<?php

namespace App\Filament\Staff\Resources\CbtTests;

use App\Actions\BuildCbtScoreSheet;
use App\Actions\Cbt\CloseCbtSession;
use App\Actions\GenerateCbtQuestionTemplateXlsx;
use App\Actions\GenerateCbtScoreSheetPdf;
use App\Actions\GenerateCbtScoreSheetXlsx;
use App\Actions\ImportCbtQuestions;
use App\Models\CbtTest;
use Carbon\CarbonImmutable;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;

/**
 * The publish/close workflow: an Admin or Exam Officer publishes a draft
 * (goes live, creating its assessment) and closes a live one, which
 * finalizes its results. Each is authorised through the policy, in the UI
 * and again when it runs.
 */
class CbtTestActions
{
    /**
     * Takes a draft straight to live in a single click, creating its
     * assessment so every completed attempt becomes an official result
     * automatically.
     */
    public static function publish(): Action
    {
        return Action::make('publish')
            ->label('Publish')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->authorize('publish')
            ->requiresConfirmation()
            ->modalDescription('The CBT goes live and its results will be recorded automatically for every registered student who completes it.')
            ->action(fn (CbtTest $record) => self::run(fn () => $record->publish(auth()->user()), 'CBT published - now live'));
    }

    /**
     * Closes a live CBT and takes it all the way: attempts still open are
     * submitted and marked, the results become official, an exam report PDF
     * is generated and saved, and the CBT's temporary questions, attempts
     * and answers are then deleted. If the report can't be generated, the
     * CBT is still closed and its results are still final - only the report
     * and cleanup are left pending, with "Finish closing" to retry.
     */
    public static function close(): Action
    {
        return Action::make('closeCbt')
            ->label('Close CBT')
            ->icon(Heroicon::OutlinedLockClosed)
            ->color('gray')
            ->authorize('close')
            ->requiresConfirmation()
            ->modalDescription('Attempts still in progress are submitted and marked, and the results become official (final). An exam report PDF is generated and saved, and the CBT\'s questions, attempts and answers are then deleted - the official scores and this CBT\'s own history are kept.')
            ->action(fn (CbtTest $record) => self::run(fn () => app(CloseCbtSession::class)->handle($record, auth()->user()), 'CBT closed, results finalized and the exam report saved'));
    }

    /**
     * Shown instead of (or alongside) Close once a CBT is closed but its
     * report/cleanup did not finish - retries just that half, since
     * finalization already happened and must never be repeated.
     */
    public static function retryCleanup(): Action
    {
        return Action::make('retryCbtCleanup')
            ->label('Finish closing (retry report & cleanup)')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('danger')
            ->authorize('retryCleanup')
            ->requiresConfirmation()
            ->modalDescription('The CBT is already closed and its results are already final. This only retries generating the exam report and deleting the temporary data - nothing about the scores changes.')
            ->action(fn (CbtTest $record) => self::run(fn () => app(CloseCbtSession::class)->handle($record, auth()->user()), 'Exam report saved and temporary data cleaned up'));
    }

    /**
     * Issues a fresh PIN for a live CBT, invalidating the old one for any
     * student who has not already started.
     */
    public static function managePin(): Action
    {
        return Action::make('regeneratePin')
            ->label(fn (CbtTest $record): string => $record->pin ? 'Regenerate PIN' : 'Generate PIN')
            ->icon(Heroicon::OutlinedKey)
            ->color('gray')
            ->authorize('managePin')
            ->requiresConfirmation()
            ->modalDescription('Issues a new PIN. Students who have not yet started need the new one; anyone already taking the CBT is unaffected.')
            ->action(function (CbtTest $record): void {
                $record->regeneratePin();
                $record->recordEvent('pin_regenerated', auth()->user());

                Notification::make()->success()->title("New PIN: {$record->pin}")->body('Share this with students before they start.')->send();
            });
    }

    /**
     * Downloads the permanent exam report PDF generated when the CBT closed.
     */
    public static function downloadReport(): Action
    {
        return Action::make('downloadReport')
            ->label('Download exam report')
            ->icon(Heroicon::OutlinedDocumentText)
            ->color('gray')
            ->authorize('downloadReport')
            ->action(fn (CbtTest $record) => response()->streamDownload(
                fn () => print Storage::disk('local')->get($record->report_path),
                basename((string) $record->report_path),
                ['Content-Type' => 'application/pdf'],
            ));
    }

    /**
     * Bulk-adds questions to a draft CBT from an Excel or CSV file. Every row is
     * checked first; the good rows are imported and the bad ones are listed by
     * row number so they can be fixed and uploaded again.
     */
    public static function importQuestions(): Action
    {
        return Action::make('importQuestions')
            ->label('Import questions')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('gray')
            ->authorize('update')
            ->modalHeading('Import questions')
            ->modalDescription('One question per row: Question, Type (mcq or true_false), Marks, Option A to F, and the Correct Answer. Download the template for the exact layout. Rows with a problem are skipped and listed by row number; questions already in this CBT are skipped.')
            ->modalSubmitActionLabel('Check and import')
            ->schema([
                FileUpload::make('file')
                    ->label('Excel (.xlsx) or CSV file')
                    ->acceptedFileTypes([
                        'text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ])
                    ->disk('local')
                    ->directory('cbt-imports')
                    ->visibility('private')
                    ->maxSize(5120)
                    ->required(),
            ])
            ->action(function (CbtTest $record, array $data): void {
                try {
                    $summary = app(ImportCbtQuestions::class)->handle($record, auth()->user(), $data['file']);
                } catch (DomainException $exception) {
                    Notification::make()->danger()->persistent()->title('Nothing was imported')->body($exception->getMessage())->send();

                    return;
                } finally {
                    Storage::disk('local')->delete($data['file']);
                }

                self::reportImport($summary);
            });
    }

    /**
     * The blank Excel template for the question import.
     */
    public static function downloadTemplate(): Action
    {
        return Action::make('downloadQuestionTemplate')
            ->label('Download question template')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->action(function () {
                $path = app(GenerateCbtQuestionTemplateXlsx::class)->handle();

                return response()->streamDownload(
                    function () use ($path): void {
                        readfile($path);
                        @unlink($path);
                    },
                    'cbt-questions-template.xlsx',
                    ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
                );
            });
    }

    /**
     * The import summary: how many questions went in, how many failed, and
     * what was wrong with each failed row.
     *
     * @param  array{imported: int, failed: int, skipped: int, errors: array<int, string>, skippedRows: array<int, string>}  $summary
     */
    public static function reportImport(array $summary): void
    {
        $lines = ["Imported: {$summary['imported']}", "Failed: {$summary['failed']}"];

        if ($summary['skipped'] > 0) {
            $lines[] = "Skipped (already in this CBT): {$summary['skipped']}";
        }

        $shown = array_slice($summary['errors'], 0, 12);
        $more = count($summary['errors']) - count($shown);
        $body = implode(' · ', $lines).($shown ? '  —  '.implode(' • ', $shown).($more > 0 ? " • and {$more} more." : '') : '');

        $notification = Notification::make()->body($body);

        if ($summary['failed'] > 0) {
            $notification->warning()->persistent()->title("{$summary['imported']} imported, {$summary['failed']} failed");
        } elseif ($summary['imported'] > 0) {
            $notification->success()->title("{$summary['imported']} question(s) imported");
        } else {
            $notification->info()->title('Nothing new to import')->body('Every question in the file is already in this CBT.');
        }

        $notification->send();
    }

    /**
     * The score sheet of a closed CBT, as PDF or Excel - the official results
     * stored by the system, for the Admin or Exam Officer of the school.
     */
    public static function downloadScores(string $format): Action
    {
        $isPdf = $format === 'pdf';

        return Action::make($isPdf ? 'downloadScoresPdf' : 'downloadScoresExcel')
            ->label($isPdf ? 'Download scores (PDF)' : 'Download scores (Excel)')
            ->icon($isPdf ? Heroicon::OutlinedPrinter : Heroicon::OutlinedTableCells)
            ->color('gray')
            ->authorize('downloadScores')
            ->action(function (CbtTest $record) use ($isPdf) {
                try {
                    $sheet = app(BuildCbtScoreSheet::class)->handle($record, auth()->user());
                } catch (DomainException $exception) {
                    Notification::make()->warning()->title($exception->getMessage())->send();

                    return null;
                }

                if ($isPdf) {
                    $pdf = app(GenerateCbtScoreSheetPdf::class)->handle($sheet);

                    return response()->streamDownload(fn () => print $pdf->output(), BuildCbtScoreSheet::fileName($sheet, 'pdf'), ['Content-Type' => 'application/pdf']);
                }

                $path = app(GenerateCbtScoreSheetXlsx::class)->handle($sheet);

                return response()->streamDownload(
                    function () use ($path): void {
                        readfile($path);
                        @unlink($path);
                    },
                    BuildCbtScoreSheet::fileName($sheet, 'xlsx'),
                    ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
                );
            });
    }

    public static function scoreDownloads(): ActionGroup
    {
        return ActionGroup::make([self::downloadScores('pdf'), self::downloadScores('xlsx')])
            ->label('Download scores')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->button()
            ->color('gray');
    }

    /**
     * Reopens a closed CBT. Only the Admin or Exam Officer of the CBT's
     * school. The dialog says exactly what happens and asks for a reason and
     * an explicit confirmation; nothing is deleted or overwritten.
     */
    public static function reopen(): Action
    {
        return Action::make('reopenCbt')
            ->label('Reopen CBT')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('warning')
            ->authorize('reopen')
            ->modalHeading('Reopen this CBT?')
            ->modalIcon(Heroicon::OutlinedExclamationTriangle)
            ->modalDescription('Reopening makes this CBT live again, with no closing time: it stays open until it is closed again. Students who have not yet submitted an attempt will be able to take it. Students who already took it keep their attempt and result exactly as they are: nothing is deleted or overwritten, and they cannot take the CBT again (one attempt per student). The results stay official, but the CBT is open for new attempts until it is closed again. Reopening is recorded in the CBT history. This is only available in the short window after closing before cleanup finishes; once the questions and attempts have been deleted, there is nothing left to reopen into - create a new CBT instead.')
            ->modalSubmitActionLabel('Yes, reopen the CBT')
            ->schema([
                Textarea::make('reason')
                    ->label('Why is it being reopened?')
                    ->required()
                    ->maxLength(1000),
                Checkbox::make('understood')
                    ->label('I understand and confirm that this CBT will be reopened.')
                    ->accepted()
                    ->required(),
            ])
            ->action(fn (CbtTest $record, array $data) => self::run(
                fn () => $record->reopen(auth()->user(), $data['reason']),
                'CBT reopened. It stays open until it is closed again.',
            ));
    }

    /**
     * The Admin's way to change a CBT's opening/closing time once the normal
     * edit form is locked (anything past draft) - most useful right after
     * reopening a CBT, which clears its closing time entirely.
     */
    public static function reschedule(): Action
    {
        return Action::make('rescheduleCbt')
            ->label('Update taking time')
            ->icon(Heroicon::OutlinedClock)
            ->color('gray')
            ->authorize('reschedule')
            ->modalHeading('Update the taking time')
            ->modalDescription('Changes when this CBT opens and closes. Leave either blank for no fixed time.')
            ->schema([
                DateTimePicker::make('starts_at')
                    ->label('Opens at')
                    ->native(false)
                    ->seconds(false)
                    ->displayFormat('d M Y, h:i A')
                    ->default(fn (CbtTest $record): ?CarbonImmutable => $record->starts_at),
                DateTimePicker::make('ends_at')
                    ->label('Closes at')
                    ->native(false)
                    ->seconds(false)
                    ->displayFormat('d M Y, h:i A')
                    ->default(fn (CbtTest $record): ?CarbonImmutable => $record->ends_at)
                    ->after('starts_at'),
            ])
            ->action(fn (CbtTest $record, array $data) => self::run(
                fn () => $record->reschedule(auth()->user(), $data['starts_at'], $data['ends_at']),
                'Taking time updated',
            ));
    }

    protected static function run(callable $change, string $message): void
    {
        try {
            $change();
        } catch (DomainException $exception) {
            Notification::make()->danger()->persistent()->title('This could not be done')->body($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()->title($message)->send();
    }
}
