<?php

namespace App\Filament\Resources\ProgressionPaths\Pages;

use App\Filament\Resources\ProgressionPaths\ProgressionPathResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProgressionPaths extends ListRecords
{
    protected static string $resource = ProgressionPathResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
