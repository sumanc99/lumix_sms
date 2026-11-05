<?php

namespace App\Filament\Staff\Resources\ResultCompilations\Pages;

use App\Filament\Resources\ResultCompilations\Pages\ListResultCompilations as AdminListResultCompilations;
use App\Filament\Staff\Resources\ResultCompilations\ResultCompilationResource;

class ListResultCompilations extends AdminListResultCompilations
{
    protected static string $resource = ResultCompilationResource::class;
}
