<?php

namespace App\Filament\Resources\PromotionRuleSets\Pages;

use App\Actions\Results\SavePromotionRuleSet;
use App\Filament\Resources\PromotionRuleSets\PromotionRuleSetResource;
use App\Models\PromotionRuleSet;
use DomainException;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class EditPromotionRuleSet extends EditRecord
{
    protected static string $resource = PromotionRuleSetResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // the policy refuses one a result policy version uses; show why instead of hiding it
            DeleteAction::make()
                ->authorizationTooltip(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var PromotionRuleSet $set */
        $set = $this->getRecord();

        return [...$data, ...app(SavePromotionRuleSet::class)->current($set), 'values_confirmed' => false];
    }

    /**
     * Saved through SavePromotionRuleSet, which checks the rules and keeps or
     * clears the confirmation.
     *
     * @param  PromotionRuleSet  $record
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(SavePromotionRuleSet::class)->handle($record->school_id, $record, $data, (bool) ($data['values_confirmed'] ?? false), auth()->user());
        } catch (InvalidArgumentException|DomainException $exception) {
            Notification::make()->danger()->title('The rule set was not saved')->body($exception->getMessage())->persistent()->send();

            throw (new Halt)->rollBackDatabaseTransaction();
        }
    }
}
