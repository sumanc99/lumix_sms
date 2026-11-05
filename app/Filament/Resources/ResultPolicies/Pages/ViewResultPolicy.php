<?php

namespace App\Filament\Resources\ResultPolicies\Pages;

use App\Filament\Resources\ResultPolicies\ResultPolicyResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\ViewRecord;

class ViewResultPolicy extends ViewRecord
{
    protected static string $resource = ResultPolicyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // the policy refuses one that has been in force; show why instead of hiding it
            DeleteAction::make()
                ->authorizationTooltip(),
        ];
    }
}
