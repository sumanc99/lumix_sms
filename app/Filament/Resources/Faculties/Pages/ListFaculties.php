<?php

namespace App\Filament\Resources\Faculties\Pages;

use App\Filament\Resources\Faculties\FacultyResource;
use App\Models\Faculty;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;

/**
 * Step 2 of Programme -> Faculties: the faculties of one programme section.
 */
class ListFaculties extends ListRecords
{
    protected static string $resource = FacultyResource::class;

    #[Locked]
    public string $programmeType;

    public function mount(string $programme = ''): void
    {
        // A programme not in the known list is a 404, same as another school's id elsewhere.
        abort_unless(array_key_exists($programme, Faculty::PROGRAMME_TYPES), 404);

        $this->programmeType = $programme;

        parent::mount();
    }

    /**
     * The resource query is already limited to the Admin's school; this only narrows it further.
     */
    protected function getTableQuery(): Builder
    {
        return parent::getTableQuery()->where('programme_type', $this->programmeType);
    }

    public function getTitle(): string|Htmlable
    {
        return Faculty::PROGRAMME_TYPES[$this->programmeType].' Faculties';
    }

    public function getBreadcrumbs(): array
    {
        return [
            FacultyResource::getUrl('index') => 'Faculties',
            Faculty::PROGRAMME_TYPES[$this->programmeType],
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('bulkCreate')
                ->label('Add in bulk')
                ->url(fn (): string => FacultyResource::getUrl('bulk-create')),
            CreateAction::make(),
        ];
    }
}
