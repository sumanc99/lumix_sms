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
        return [
            Action::make('submitForReview')
                ->label('Save & submit for review')
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->color('success')
                ->authorize('submit')
                ->requiresConfirmation()
                ->modalDescription('Saves your changes and sends the CBT to the Exam Officer. You cannot edit it while it is being reviewed.')
                ->action(function (): void {
                    $this->save(shouldRedirect: false, shouldSendSavedNotification: false);

                    try {
                        $this->getRecord()->fresh()->submitForReview();
                    } catch (DomainException $exception) {
                        Notification::make()->danger()->persistent()->title('This CBT is not ready to submit')->body($exception->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title('Submitted for review')->send();

                    $this->redirect(CbtTestResource::getUrl('view', ['record' => $this->getRecord()]));
                }),
            CbtTestActions::importQuestions()
                ->color('primary')
                ->after(fn () => $this->redirect(CbtTestResource::getUrl('edit', ['record' => $this->getRecord()]))),
            CbtTestActions::downloadTemplate(),
            ViewAction::make(),
            DeleteAction::make()
                ->successRedirectUrl(fn (): string => CbtTestResource::getUrl('list', ['course' => $this->getRecord()->course_id])),
        ];
    }
}
