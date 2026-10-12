<?php

namespace App\Filament\Staff\Resources\CbtTests\Pages;

use App\Filament\Staff\Resources\CbtTests\CbtTestActions;
use App\Filament\Staff\Resources\CbtTests\CbtTestResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewCbtTest extends ViewRecord
{
    protected static string $resource = CbtTestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            CbtTestActions::importQuestions()
                ->color('primary')
                ->after(fn () => $this->redirect(CbtTestResource::getUrl('view', ['record' => $this->getRecord()]))),
            CbtTestActions::publish(),
            CbtTestActions::managePin(),
            CbtTestActions::scoreDownloads(),
            CbtTestActions::downloadReport(),
            CbtTestActions::reopen(),
            CbtTestActions::close(),
            CbtTestActions::retryCleanup(),
            CbtTestActions::reschedule(),
        ];
    }
}
