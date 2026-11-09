<?php

namespace App\Filament\Resources\Promotions\Pages;

use App\Actions\Results\BuildPromotionReports;
use App\Actions\Results\EvaluatePromotions;
use App\Actions\Results\GeneratePromotionReports;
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
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The year's promotions to decide, by what they need: recommended promotions
 * to approve, ones to look at more closely, students not meeting the
 * promotion rule, then approved ones ready to apply and those applied; the
 * promotion reports to download.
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
            Action::make('download')
                ->label('Download')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->visible(fn (): bool => auth()->user()->can('viewAny', PromotionDecision::class))
                ->modalWidth('xl')
                ->modalDescription('The promotion list (every student by outcome, with graduating students\' classes) or the failed and outstanding courses list, for one year, department and level. Provisional until every decision is approved or applied.')
                ->modalSubmitActionLabel('Download')
                ->schema(fn (): array => PromotionResource::reportFields())
                ->action(function (array $data): ?StreamedResponse {
                    $department = Department::query()->where('school_id', auth()->user()->school_id)->findOrFail($data['department_id']);
                    $reports = app(GeneratePromotionReports::class);
                    $fileName = BuildPromotionReports::fileName($data['report'], $department, $data['level_code'], $data['academic_year'], $data['format']);

                    try {
                        if ($data['format'] === 'pdf') {
                            $output = $reports->pdf($data['report'], $department, $data['level_code'], $data['academic_year'])->output();

                            return response()->streamDownload(fn () => print ($output), $fileName, ['Content-Type' => 'application/pdf']);
                        }

                        $path = $reports->xlsx($data['report'], $department, $data['level_code'], $data['academic_year']);
                    } catch (DomainException $exception) {
                        Notification::make()->danger()->title('Nothing to download')->body($exception->getMessage())->persistent()->send();

                        return null;
                    }

                    return response()->streamDownload(function () use ($path): void {
                        readfile($path);
                        @unlink($path);
                    }, $fileName, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
                }),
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
