<?php

namespace App\Filament\Staff\Resources\ResultCompilations;

use App\Filament\Resources\ResultCompilations\ResultCompilationResource as AdminResultCompilationResource;
use App\Filament\Staff\Resources\ResultCompilations\Pages\ListResultCompilations;
use App\Filament\Staff\Resources\ResultCompilations\Pages\ViewResultCompilation;

/**
 * The same results screens in the staff panel: the Exam Officer compiles
 * results too.
 */
class ResultCompilationResource extends AdminResultCompilationResource
{
    public static function getPages(): array
    {
        return [
            'index' => ListResultCompilations::route('/'),
            'view' => ViewResultCompilation::route('/{record}'),
        ];
    }
}
