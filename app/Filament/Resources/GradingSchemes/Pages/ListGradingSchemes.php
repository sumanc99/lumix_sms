<?php

namespace App\Filament\Resources\GradingSchemes\Pages;

use App\Actions\Results\CreateGradingSchemeFromTemplate;
use App\Actions\Results\GradingSchemeTemplates;
use App\Filament\Resources\GradingSchemes\GradingSchemeResource;
use App\Models\GradingScheme;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListGradingSchemes extends ListRecords
{
    protected static string $resource = GradingSchemeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('fromTemplate')
                ->label('Create from template')
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->color('gray')
                ->visible(fn (): bool => auth()->user()->can('create', GradingScheme::class))
                ->modalDescription('Copies a template into this school as a new, unconfirmed scheme. Check every value with the school, change what differs, then confirm it.')
                ->schema([
                    Select::make('template')
                        ->options(GradingSchemeTemplates::options())
                        ->required(),
                    TextInput::make('name')
                        ->maxLength(255)
                        ->helperText('Leave blank to use the template\'s name.'),
                ])
                ->action(function (array $data): void {
                    try {
                        $scheme = app(CreateGradingSchemeFromTemplate::class)->handle(auth()->user()->school_id, $data['template'], auth()->user(), $data['name'] ?? null);
                    } catch (DomainException $exception) {
                        Notification::make()->danger()->title($exception->getMessage())->send();

                        return;
                    }

                    $this->redirect(GradingSchemeResource::getUrl('edit', ['record' => $scheme]));
                }),
            CreateAction::make(),
        ];
    }
}
