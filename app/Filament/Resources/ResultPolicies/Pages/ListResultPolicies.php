<?php

namespace App\Filament\Resources\ResultPolicies\Pages;

use App\Actions\Results\CreateResultPolicyFromTemplate;
use App\Actions\Results\GradingSchemeTemplates;
use App\Filament\Resources\ResultPolicies\ResultPolicyResource;
use App\Models\ResultPolicy;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListResultPolicies extends ListRecords
{
    protected static string $resource = ResultPolicyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('fromTemplate')
                ->label('Create from template')
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->color('gray')
                ->visible(fn (): bool => auth()->user()->can('create', ResultPolicy::class))
                ->modalDescription('Adds a draft version using the school\'s copy of the template\'s grading scheme and promotion rules (copied now if the school has none), with the template\'s settings. Check and confirm the scheme and rules, then activate the version.')
                ->schema([
                    Select::make('template')
                        ->options(GradingSchemeTemplates::options())
                        ->required(),
                    Select::make('scope')
                        ->label('Applies to')
                        ->options(ResultPolicy::scopeOptions())
                        ->required(),
                ])
                ->action(function (array $data): void {
                    try {
                        $version = app(CreateResultPolicyFromTemplate::class)->handle(auth()->user()->school_id, $data['template'], $data['scope'], auth()->user());
                    } catch (DomainException $exception) {
                        Notification::make()->danger()->title($exception->getMessage())->send();

                        return;
                    }

                    $this->redirect(ResultPolicyResource::getUrl('view', ['record' => $version->result_policy_id]));
                }),
            CreateAction::make(),
        ];
    }
}
