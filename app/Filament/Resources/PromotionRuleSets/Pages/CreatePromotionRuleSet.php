<?php

namespace App\Filament\Resources\PromotionRuleSets\Pages;

use App\Actions\Results\SavePromotionRuleSet;
use App\Filament\Resources\PromotionRuleSets\PromotionRuleSetResource;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class CreatePromotionRuleSet extends CreateRecord
{
    protected static string $resource = PromotionRuleSetResource::class;

    /**
     * Saved through SavePromotionRuleSet, which checks the rules and records
     * the confirmation.
     */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(SavePromotionRuleSet::class)->handle(auth()->user()->school_id, null, $data, (bool) ($data['values_confirmed'] ?? false), auth()->user());
        } catch (InvalidArgumentException|DomainException $exception) {
            Notification::make()->danger()->title('The rule set was not saved')->body($exception->getMessage())->persistent()->send();

            throw (new Halt)->rollBackDatabaseTransaction();
        }
    }

    protected function getRedirectUrl(): string
    {
        return PromotionRuleSetResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
