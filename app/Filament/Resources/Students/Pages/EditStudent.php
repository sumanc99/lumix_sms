<?php

namespace App\Filament\Resources\Students\Pages;

use App\Filament\Resources\Students\StudentResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStudent extends EditRecord
{
    protected static string $resource = StudentResource::class;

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

    protected function getRedirectUrl(): ?string
    {
        return $this->listUrl();
    }

    protected function getHeaderActions(): array
    {
        return [
            // the policy refuses a student with results; show why instead of hiding it
            DeleteAction::make()
                ->authorizationTooltip()
                ->before(function (): void {
                    $this->deleteRedirectUrl = $this->listUrl();
                })
                ->successRedirectUrl(fn (): string => $this->deleteRedirectUrl),
        ];
    }

    protected function listUrl(): string
    {
        return StudentResource::getListUrl($this->getRecord()->department_id, $this->getRecord()->level ?: null);
    }
}
