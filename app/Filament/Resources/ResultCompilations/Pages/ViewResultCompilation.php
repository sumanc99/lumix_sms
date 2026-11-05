<?php

namespace App\Filament\Resources\ResultCompilations\Pages;

use App\Actions\Results\CompileResultBatch;
use App\Filament\Resources\ResultCompilations\ResultCompilationResource;
use App\Models\ResultCompilation;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewResultCompilation extends ViewRecord
{
    protected static string $resource = ResultCompilationResource::class;

    public function getTitle(): string
    {
        /** @var ResultCompilation $batch */
        $batch = $this->getRecord();

        return "Results: {$batch->department->name}, {$batch->level_code}, {$batch->academicSession->name}";
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('compileAgain')
                ->label('Compile again')
                ->icon(Heroicon::OutlinedArrowPath)
                ->visible(fn (): bool => auth()->user()->can('update', $this->getRecord()) && $this->getRecord()->canBeRecompiled())
                ->requiresConfirmation()
                ->modalDescription('Works the results out again from the marks and the policy in force now, replacing these.')
                ->action(function (): void {
                    /** @var ResultCompilation $batch */
                    $batch = $this->getRecord();

                    try {
                        app(CompileResultBatch::class)->handle($batch->academicSession, $batch->department, $batch->level_code, auth()->user());
                    } catch (DomainException $exception) {
                        Notification::make()->danger()->title('Not compiled')->body($exception->getMessage())->persistent()->send();

                        return;
                    }

                    $this->getRecord()->refresh();
                    Notification::make()->success()->title('Results compiled again')->send();
                    $this->redirect(static::getResource()::getUrl('view', ['record' => $batch]));
                }),
        ];
    }
}
