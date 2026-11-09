<?php

namespace App\Filament\Resources\ResultCompilations\Pages;

use App\Actions\Results\BuildBroadsheet;
use App\Actions\Results\CompileResultBatch;
use App\Actions\Results\GenerateBroadsheet;
use App\Actions\Results\ResultBatchLifecycle;
use App\Filament\Resources\ResultCompilations\ResultCompilationResource;
use App\Models\PromotionDecision;
use App\Models\ResultCompilation;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A batch of results and the steps it can take next: compile again, submit,
 * approve, finalize (or all three at once), discard, reopen. Each button only
 * shows when the step is possible and the user may take it; the lifecycle
 * action checks everything again.
 */
class ViewResultCompilation extends ViewRecord
{
    protected static string $resource = ResultCompilationResource::class;

    public function getTitle(): string
    {
        $batch = $this->batch();

        return "Results: {$batch->department->name}, {$batch->level_code}, {$batch->academicSession->name}";
    }

    protected function getHeaderActions(): array
    {
        $lifecycle = app(ResultBatchLifecycle::class);
        $canManage = fn (): bool => auth()->user()->can('update', $this->batch());
        $at = fn (string ...$statuses): bool => $canManage() && in_array($this->batch()->status, $statuses, true) && ! $this->batch()->is_stale;
        $warning = fn (string $text): string => trim($text.' '.($lifecycle->samePersonWarning($this->batch(), auth()->user()) ?? ''));

        return [
            ActionGroup::make([
                Action::make('broadsheetPdf')
                    ->label('Broadsheet (PDF)')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->action(fn (): StreamedResponse => response()->streamDownload(
                        fn () => print (app(GenerateBroadsheet::class)->pdf($this->batch())->output()),
                        BuildBroadsheet::fileName($this->batch(), 'pdf'),
                        ['Content-Type' => 'application/pdf'],
                    )),
                Action::make('broadsheetXlsx')
                    ->label('Broadsheet (Excel)')
                    ->icon(Heroicon::OutlinedTableCells)
                    ->action(function (): StreamedResponse {
                        $path = app(GenerateBroadsheet::class)->xlsx($this->batch());

                        return response()->streamDownload(function () use ($path): void {
                            readfile($path);
                            @unlink($path);
                        }, BuildBroadsheet::fileName($this->batch(), 'xlsx'), ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
                    }),
            ])
                ->label('Download')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->button()
                ->color('gray')
                ->visible(fn (): bool => auth()->user()->can('view', $this->batch()) && $this->batch()->status !== ResultCompilation::DISCARDED),
            Action::make('compileAgain')
                ->label('Compile again')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color(fn (): string => $this->batch()->is_stale ? 'warning' : 'gray')
                ->visible(fn (): bool => $canManage() && $this->batch()->canBeRecompiled())
                ->requiresConfirmation()
                ->modalDescription('Works the results out again from the marks and the policy in force now, replacing these.')
                ->action(function (): void {
                    $batch = $this->batch();

                    $this->run(fn () => app(CompileResultBatch::class)->handle($batch->academicSession, $batch->department, $batch->level_code, auth()->user()), 'Results compiled again');
                }),
            Action::make('submit')
                ->label('Submit')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->visible(fn (): bool => $at(ResultCompilation::COMPILED))
                ->requiresConfirmation()
                ->modalDescription(fn (): string => $warning('Sends these results for approval. They can\'t be compiled again unless something they depend on changes.'))
                ->action(fn () => $this->run(fn () => $lifecycle->submit($this->batch(), auth()->user()), 'Results submitted')),
            Action::make('approve')
                ->label('Approve')
                ->icon(Heroicon::OutlinedCheck)
                ->visible(fn (): bool => $at(ResultCompilation::SUBMITTED))
                ->requiresConfirmation()
                ->modalDescription(fn (): string => $warning('Approves these results, ready to be finalized.'))
                ->action(fn () => $this->run(fn () => $lifecycle->approve($this->batch(), auth()->user()), 'Results approved')),
            Action::make('finalize')
                ->label('Finalize')
                ->icon(Heroicon::OutlinedLockClosed)
                ->color('success')
                ->visible(fn (): bool => $at(ResultCompilation::APPROVED) && $lifecycle->userCanFinalize($this->batch(), auth()->user()))
                ->requiresConfirmation()
                ->modalDescription(fn (): string => $warning('Makes these results official. The students\' opening balances lock, and changing the results later needs a reopen with a reason.'))
                ->action(fn () => $this->run(fn () => $lifecycle->finalize($this->batch(), auth()->user()), 'Results finalized')),
            Action::make('submitApproveFinalize')
                ->label('Submit, approve and finalize')
                ->icon(Heroicon::OutlinedForward)
                ->color('success')
                ->visible(fn (): bool => $at(ResultCompilation::COMPILED) && $lifecycle->userCanFinalize($this->batch(), auth()->user()))
                ->requiresConfirmation()
                ->modalDescription(fn (): string => $warning('Takes all three steps at once, for when one person does them all. Each is recorded. The results become official: the students\' opening balances lock, and changing them later needs a reopen with a reason.'))
                ->action(fn () => $this->run(fn () => $lifecycle->submitApproveAndFinalize($this->batch(), auth()->user()), 'Results finalized')),
            Action::make('reopen')
                ->label('Reopen')
                ->icon(Heroicon::OutlinedLockOpen)
                ->color('warning')
                ->visible(fn (): bool => $canManage() && $this->batch()->status === ResultCompilation::FINALIZED && $lifecycle->userCanReopen($this->batch(), auth()->user()))
                ->modalDescription(function () use ($lifecycle): string {
                    $preview = $lifecycle->reopenPreview($this->batch());
                    $text = 'Opens these official results so they can be corrected and compiled again. Say why; it is recorded.';

                    if ($preview['later_results'] > 0) {
                        $text .= " When they are compiled again, the cumulative figures (CTCR, CTGP, CGPA) of {$preview['later_results']} later semester result(s) of {$preview['students']} student(s) are restated and recorded; those semesters' own GPAs stay. Later results affected: ".implode('; ', $preview['batches']).'.';
                    }

                    if ($preview['promotions'] !== []) {
                        $text .= ' Promotion decisions for these students this year: '.collect($preview['promotions'])->map(fn (int $count, string $status): string => $count.' '.mb_strtolower(PromotionDecision::STATUSES[$status] ?? $status))->implode(', ')
                            .($preview['graduations'] > 0 ? " ({$preview['graduations']} graduated)" : '')
                            .'. Nothing can be decided until the results are finalized again; any that change are replaced by a new recommendation, and applied ones are never undone.';
                    }

                    return $text;
                })
                ->schema([Textarea::make('reason')->required()->rows(3)])
                ->action(fn (array $data) => $this->run(fn () => $lifecycle->reopen($this->batch(), $data['reason'], auth()->user()), 'Results reopened')),
            ActionGroup::make([
                Action::make('discard')
                    ->label('Discard results')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible(fn (): bool => $canManage() && $this->batch()->status === ResultCompilation::COMPILED && ! $this->batch()->wasEverFinalized())
                    ->requiresConfirmation()
                    ->modalDescription('Throws these results away (the history stays). They can be compiled again later.')
                    ->schema([Textarea::make('reason')->required()->rows(2)])
                    ->action(fn (array $data) => $this->run(fn () => $lifecycle->discard($this->batch(), $data['reason'], auth()->user()), 'Results discarded')),
            ])
                ->icon(Heroicon::OutlinedEllipsisVertical)
                ->color('gray')
                ->visible(fn (): bool => $canManage() && $this->batch()->status === ResultCompilation::COMPILED && ! $this->batch()->wasEverFinalized()),
        ];
    }

    protected function batch(): ResultCompilation
    {
        /** @var ResultCompilation */
        return $this->getRecord();
    }

    /**
     * @param  callable(): mixed  $step
     */
    protected function run(callable $step, string $done): void
    {
        try {
            $step();
        } catch (DomainException $exception) {
            Notification::make()->danger()->title('Not done')->body($exception->getMessage())->persistent()->send();

            return;
        }

        $this->getRecord()->refresh();
        Notification::make()->success()->title($done)->send();
        $this->redirect(static::getResource()::getUrl('view', ['record' => $this->getRecord()]));
    }
}
