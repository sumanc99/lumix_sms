<?php

namespace App\Filament\Resources\Promotions\Pages;

use App\Actions\Results\ManagePromotionDecisions;
use App\Filament\Resources\Promotions\PromotionResource;
use App\Models\PromotionDecision;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;

/**
 * One student's promotion: approve it (or another outcome the rules have,
 * with a reason), reject it, or apply it. ManagePromotionDecisions checks
 * everything again.
 */
class ViewPromotion extends ViewRecord
{
    protected static string $resource = PromotionResource::class;

    public function getTitle(): string
    {
        $decision = $this->decision();

        return "Promotion {$decision->academic_year}: {$decision->student->name}";
    }

    protected function getHeaderActions(): array
    {
        $promotions = app(ManagePromotionDecisions::class);
        $canDecide = fn (string ...$statuses): bool => $this->decision()->is_current
            && in_array($this->decision()->status, $statuses, true)
            && auth()->user()->can('update', $this->decision());

        return [
            Action::make('approve')
                ->label(fn (): string => $this->decision()->status === PromotionDecision::APPROVED ? 'Change decision' : 'Approve')
                ->icon(Heroicon::OutlinedCheck)
                ->color(fn (): string => $this->decision()->status === PromotionDecision::APPROVED ? 'gray' : 'primary')
                ->visible(fn (): bool => $canDecide(PromotionDecision::RECOMMENDED, PromotionDecision::REJECTED, PromotionDecision::APPROVED))
                ->fillForm(fn (): array => ['outcome' => $this->decision()->outcome(), 'reason' => $this->decision()->override_reason])
                ->schema(fn (): array => [
                    Select::make('outcome')
                        ->label('Outcome')
                        ->options(collect($this->decision()->outcomes)->keys()->mapWithKeys(fn (string $outcome): array => [
                            $outcome => PromotionResource::outcomeLabel($outcome).' — '.PromotionResource::movementLabel($promotions->movementFor($this->decision(), $outcome)).($outcome === $this->decision()->recommended_outcome ? ' (recommended)' : ''),
                        ])->all())
                        ->required()
                        ->live(),
                    Textarea::make('reason')
                        ->label('Why not the recommended outcome')
                        ->helperText('Recorded with the decision.')
                        ->rows(2)
                        ->visible(fn (Get $get): bool => $get('outcome') !== $this->decision()->recommended_outcome)
                        ->required(fn (Get $get): bool => $get('outcome') !== $this->decision()->recommended_outcome),
                    Textarea::make('note')->label('Note (optional)')->rows(2),
                ])
                ->action(fn (array $data) => $this->decide(fn () => $promotions->approve($this->decision(), auth()->user(), $data['outcome'], $data['reason'] ?? null, $data['note'] ?? null), 'Decision approved')),
            Action::make('apply')
                ->label('Apply')
                ->icon(Heroicon::OutlinedForward)
                ->color('success')
                ->visible(fn (): bool => $canDecide(PromotionDecision::APPROVED) && ! $this->decision()->replacesAnAppliedDecision())
                ->requiresConfirmation()
                ->modalDescription(fn (): string => "{$this->decision()->student->name}: ".PromotionResource::movementLabel($this->decision()->movement()).'. Recorded in their level history. Only once the current session is in the next academic year; it can\'t be undone.')
                ->action(fn () => $this->decide(fn () => $promotions->apply($this->decision(), auth()->user()), 'Promotion applied')),
            Action::make('reject')
                ->label('Reject')
                ->icon(Heroicon::OutlinedXMark)
                ->color('danger')
                ->visible(fn (): bool => $canDecide(PromotionDecision::RECOMMENDED, PromotionDecision::APPROVED))
                ->modalDescription('Nothing is applied for this student. It can be approved later.')
                ->schema([Textarea::make('note')->label('Why it is rejected')->required()->rows(2)])
                ->action(fn (array $data) => $this->decide(fn () => $promotions->reject($this->decision(), $data['note'], auth()->user()), 'Decision rejected')),
        ];
    }

    protected function decision(): PromotionDecision
    {
        /** @var PromotionDecision */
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
