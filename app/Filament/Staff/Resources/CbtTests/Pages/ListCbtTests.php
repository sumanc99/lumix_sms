<?php

namespace App\Filament\Staff\Resources\CbtTests\Pages;

use App\Filament\Staff\Resources\CbtTests\CbtTestActions;
use App\Filament\Staff\Resources\CbtTests\CbtTestResource;
use App\Models\CbtTest;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

/**
 * Every CBT of the school, in one flat, searchable table - no department ->
 * level -> course drill-down to find one. Manage Live/Closed CBTs cover the
 * common day-to-day operational cases already (status-scoped shortcuts);
 * this page is where a CBT is actually authored - created, written, and
 * published - and the only place drafts are visible at all.
 */
class ListCbtTests extends ListRecords
{
    protected static string $resource = CbtTestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')
                ->label('New CBT')
                ->icon('heroicon-o-plus')
                ->url(fn (): string => CbtTestResource::getUrl('create'))
                ->visible(fn (): bool => auth()->user()->can('create', CbtTest::class)),
            CbtTestActions::downloadTemplate(),
        ];
    }
}
