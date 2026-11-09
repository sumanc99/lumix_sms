<?php

namespace App\Filament\Resources\Promotions\Pages;

use App\Actions\Results\EvaluatePromotions;
use App\Filament\Resources\Promotions\PromotionResource;
use App\Models\Department;
use App\Models\PromotionDecision;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/**
 * The year's promotions to decide, by what they need: recommended promotions
 * to approve, ones to look at more closely, students not meeting the
 * promotion rule, then approved ones ready to apply and those applied.
 */
class ListPromotions extends ListRecords
{
    protected static string $resource = PromotionResource::class;

    public function getTabs(): array
    {
        $toDecide = fn (Builder $query): Builder => $query->where('status', PromotionDecision::RECOMMENDED);
        $needsLooking = fn (Builder $query): Builder => $query->where(fn (Builder $query) => $query
            ->whereJsonLength('warnings', '>', 0)
            ->orWhereHas('supersedes', fn (Builder $query) => $query->whereNotNull('applied_at')));
        $plain = fn (Builder $query): Builder => $query
            ->whereJsonLength('warnings', 0)
            ->whereDoesntHave('supersedes', fn (Builder $query) => $query->whereNotNull('applied_at'));

        return [
            'recommended' => Tab::make('Recommended')
                ->modifyQueryUsing(fn (Builder $query): Builder => $plain($toDecide($query))->where('recommended_outcome', 'promote')),
            'needs_review' => Tab::make('Needs review')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where(fn (Builder $query) => $needsLooking($toDecide($query))->orWhere('status', PromotionDecision::REJECTED))),
            'not_meeting' => Tab::make('Not meeting')
                ->modifyQueryUsing(fn (Builder $query): Builder => $plain($toDecide($query))->where('recommended_outcome', '!=', 'promote')),
            'approved' => Tab::make('Approved, to apply')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', PromotionDecision::APPROVED)),
            'applied' => Tab::make('Applied')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', PromotionDecision::APPLIED)),
            'all' => Tab::make('All'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'recommended';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('evaluate')
                ->label('Work out promotions')
                ->icon(Heroicon::OutlinedCalculator)
                ->visible(fn (): bool => auth()->user()->can('create', PromotionDecision::class))
                ->modalWidth('2xl')
                ->modalDescription('Works out what the promotion rules recommend for every student of a department and level, once every semester of the year is finalized. This also happens on its own when the last semester is finalized. Decisions whose results didn\'t change are kept; changed ones are replaced by a new recommendation.')
                ->modalSubmitActionLabel('Work out')
                ->schema(fn (): array => PromotionResource::evaluateFields())
                ->action(function (array $data): void {
                    try {
                        $counts = app(EvaluatePromotions::class)->handle(
                            Department::query()->where('school_id', auth()->user()->school_id)->findOrFail($data['department_id']),
                            $data['level_code'],
                            $data['academic_year'],
                            auth()->user(),
                        );
                    } catch (DomainException $exception) {
                        Notification::make()->danger()->title('Not worked out')->body($exception->getMessage())->persistent()->send();

                        return;
                    }

                    Notification::make()
                        ->success()
                        ->title('Promotions worked out')
                        ->body("{$counts['recommended']} new, {$counts['superseded']} replaced because their results changed, {$counts['unchanged']} unchanged.")
                        ->send();
                }),
        ];
    }
}
