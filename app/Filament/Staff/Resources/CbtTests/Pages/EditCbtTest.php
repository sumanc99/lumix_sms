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

    /**
     * Filament nulls $this->record right after a successful delete, before
     * successRedirectUrl is evaluated, so the destination has to be captured
     * earlier - in ->before(), while the record still exists. It's stored
     * here rather than in a local variable closed over by both callbacks,
     * because getHeaderActions() is rebuilt more than once per request, so
     * the two closures can end up on different Action instances; a property
     * on $this is shared by all of them.
     */
    protected ?string $deleteRedirectUrl = null;

    protected function getHeaderActions(): array
    {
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
                ->before(function (): void {
                    $this->deleteRedirectUrl = CbtTestResource::getUrl('list', ['course' => $this->getRecord()->course_id]);
                })
                ->successRedirectUrl(fn (): string => $this->deleteRedirectUrl),
        ];
    }
}
