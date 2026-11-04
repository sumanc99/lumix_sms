<?php

namespace App\Filament\Resources\PromotionRuleSets\Pages;

use App\Actions\Results\CreatePromotionRuleSetFromTemplate;
use App\Actions\Results\PromotionRuleSetTemplates;
use App\Filament\Resources\PromotionRuleSets\PromotionRuleSetResource;
use App\Models\PromotionRuleSet;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListPromotionRuleSets extends ListRecords
{
    protected static string $resource = PromotionRuleSetResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('fromTemplate')
                ->label('Create from template')
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->color('gray')
                ->visible(fn (): bool => auth()->user()->can('create', PromotionRuleSet::class))
                ->modalDescription('Copies a template into this school as a new, unconfirmed rule set. Check the rules with the school, change what differs, then confirm it.')
                ->schema([
                    Select::make('template')
                        ->options(PromotionRuleSetTemplates::options())
                        ->required(),
                    TextInput::make('name')
                        ->maxLength(255)
                        ->helperText('Leave blank to use the template\'s name.'),
                ])
                ->action(function (array $data): void {
                    try {
                        $set = app(CreatePromotionRuleSetFromTemplate::class)->handle(auth()->user()->school_id, $data['template'], auth()->user(), $data['name'] ?? null);
                    } catch (DomainException $exception) {
                        Notification::make()->danger()->title($exception->getMessage())->send();

                        return;
                    }

                    $this->redirect(PromotionRuleSetResource::getUrl('edit', ['record' => $set]));
                }),
            CreateAction::make(),
        ];
    }
}
