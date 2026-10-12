<?php

namespace App\Filament\Staff\Resources\CbtTests\Pages;

use App\Filament\Staff\Resources\CbtTests\CbtTestActions;
use App\Filament\Staff\Resources\CbtTests\CbtTestResource;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditCbtTest extends EditRecord
{
    protected static string $resource = CbtTestResource::class;

    protected function getHeaderActions(): array
    {
        $listUrl = null;

        return [
            Action::make('publish')
                ->label('Save & publish')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('success')
                ->authorize('publish')
                ->requiresConfirmation()
                ->modalDescription('Saves your changes and publishes the CBT: it goes live and its results will be recorded automatically for every registered student who completes it.')
                ->action(function (): void {
                    $this->save(shouldRedirect: false, shouldSendSavedNotification: false);

                    try {
                        $this->getRecord()->fresh()->publish(auth()->user());
                    } catch (DomainException $exception) {
                        Notification::make()->danger()->persistent()->title('This could not be published')->body($exception->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title('CBT published - now live')->send();

                    $this->redirect(CbtTestResource::getUrl('view', ['record' => $this->getRecord()]));
                }),
            CbtTestActions::importQuestions()
                ->color('primary')
                ->after(fn () => $this->redirect(CbtTestResource::getUrl('edit', ['record' => $this->getRecord()]))),
            CbtTestActions::downloadTemplate(),
            ViewAction::make(),
            DeleteAction::make()
                // the record is gone (and Filament nulls $this->record) by the
                // time successRedirectUrl is evaluated, so the URL must be
                // captured beforehand, while the record still exists
                ->before(function () use (&$listUrl): void {
                    $listUrl = CbtTestResource::getUrl('list', ['course' => $this->getRecord()->course_id]);
                })
                ->successRedirectUrl(fn (): string => $listUrl),
        ];
    }
}
