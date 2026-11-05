<?php

namespace App\Filament\Staff\Resources\ResultCompilations\Pages;

use App\Filament\Resources\ResultCompilations\Pages\ViewResultCompilation as AdminViewResultCompilation;
use App\Filament\Staff\Resources\ResultCompilations\ResultCompilationResource;

class ViewResultCompilation extends AdminViewResultCompilation
{
    protected static string $resource = ResultCompilationResource::class;
}
