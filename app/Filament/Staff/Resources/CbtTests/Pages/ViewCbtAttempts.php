<?php

namespace App\Filament\Staff\Resources\CbtTests\Pages;

use App\Filament\Pages\ManageLiveCbts as AdminManageLiveCbts;
use App\Filament\Staff\Pages\ManageLiveCbts as StaffManageLiveCbts;
use App\Filament\Staff\Resources\CbtTests\CbtTestResource;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;

/**
 * Just the Attempts relation manager, with none of the CBT's own info/
 * questions above it - the direct destination for "View students" on the
 * Manage Live CBTs page, so checking on students never has to load (or
 * scroll past) the full ViewCbtTest page.
 */
class ViewCbtAttempts extends ViewRecord
{
    protected static string $resource = CbtTestResource::class;

    public function getTitle(): string
    {
        return "Attempts: {$this->getRecord()->title}";
    }

    /**
     * Leads back to Manage Live CBTs - the only page that links here - not
     * CBT Tests' own default chain.
     */
    public function getBreadcrumbs(): array
    {
        $manageLiveCbts = Filament::getCurrentPanel()?->getId() === 'admin' ? AdminManageLiveCbts::class : StaffManageLiveCbts::class;

        return [
            $manageLiveCbts::getUrl() => 'Manage Live CBTs',
            $this->getTitle(),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getRelationManagersContentComponent(),
        ]);
    }
}
