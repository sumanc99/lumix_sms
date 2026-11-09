<?php

namespace App\Filament\Resources\ScoreAdjustments\Pages;

use App\Actions\Results\ManageScoreAdjustments;
use App\Filament\Resources\ScoreAdjustments\ScoreAdjustmentResource;
use App\Models\ScoreAdjustmentBatch;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/**
 * One adjustment, what it changes for each student, and approving or
 * rejecting it. A fail→pass change asked for by the person approving needs
 * the school's self-approval setting, a reason and a confirmation;
 * ManageScoreAdjustments checks everything again.
 */
class ViewScoreAdjustment extends ViewRecord
{
    protected static string $resource = ScoreAdjustmentResource::class;

    public function getTitle(): string
    {
        $batch = $this->batch();

        return ScoreAdjustmentBatch::KINDS[$batch->kind].": {$batch->course->code}, {$batch->academicSession->name}";
    }

    protected function getHeaderActions(): array
    {
        $adjustments = app(ManageScoreAdjustments::class);
        $canDecide = fn (): bool => $this->batch()->isPending() && auth()->user()->can('update', $this->batch());
        $ownFailToPass = fn (): bool => $adjustments->needsSecondPerson($this->batch(), auth()->user());
        $blocked = fn (): bool => $ownFailToPass() && ! $adjustments->selfApprovalAllowed($this->batch());

        return [
            Action::make('approve')
                ->label('Approve')
                ->icon(Heroicon::OutlinedCheck)
                ->color('success')
                ->visible($canDecide)
                ->disabled($blocked)
                ->tooltip(fn (): ?string => $blocked() ? 'It turns a fail into a pass and you asked for it: another person has to approve it.' : null)
                ->requiresConfirmation()
                ->modalDescription(fn (): string => $this->batch()->kind === ScoreAdjustmentBatch::CORRECTION
                    ? 'Changes the mark. Compiled results it changes become out of date and need compiling again. Refused while they are finalized.'
                    : 'The moderation goes on these students\' course totals the next time their results are compiled. Compiled results it changes become out of date. Refused while they are finalized.')
                ->schema(fn (): array => [
                    Textarea::make('note')->label('Note (optional)')->rows(2),
                    ...($ownFailToPass() ? [
                        Textarea::make('self_approval_reason')
                            ->label('Why you are approving your own fail → pass change')
                            ->helperText('It is recorded, and the adjustment is listed as self-approved.')
                            ->required()
                            ->rows(2),
                        Checkbox::make('confirmed')
                            ->label('I confirm I am approving a change I asked for that turns a fail into a pass.')
                            ->accepted(),
                    ] : []),
                ])
                ->action(fn (array $data) => $this->decide(fn () => $adjustments->approve(
                    $this->batch(),
                    auth()->user(),
                    $data['note'] ?? null,
                    $data['self_approval_reason'] ?? null,
                    (bool) ($data['confirmed'] ?? false),
                ), 'Adjustment approved')),
            Action::make('reject')
                ->label('Reject')
                ->icon(Heroicon::OutlinedXMark)
                ->color('danger')
                ->visible($canDecide)
                ->schema([Textarea::make('note')->label('Why it is rejected')->required()->rows(2)])
                ->action(fn (array $data) => $this->decide(fn () => $adjustments->reject($this->batch(), $data['note'], auth()->user()), 'Adjustment rejected')),
        ];
    }

    protected function batch(): ScoreAdjustmentBatch
    {
        /** @var ScoreAdjustmentBatch */
        return $this->getRecord();
    }

    /**
     * @param  callable(): mixed  $step
     */
    protected function decide(callable $step, string $done): void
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
