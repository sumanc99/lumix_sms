<?php

namespace App\Filament\Staff\Resources\ScoreAdjustments;

use App\Filament\Resources\ScoreAdjustments\ScoreAdjustmentResource as AdminScoreAdjustmentResource;
use App\Filament\Staff\Resources\ScoreAdjustments\Pages\ListScoreAdjustments;
use App\Filament\Staff\Resources\ScoreAdjustments\Pages\ViewScoreAdjustment;

/**
 * The same score adjustment screens in the staff panel: the Exam Officer
 * asks for and decides adjustments too.
 */
class ScoreAdjustmentResource extends AdminScoreAdjustmentResource
{
    public static function getPages(): array
    {
        return [
            'index' => ListScoreAdjustments::route('/'),
            'view' => ViewScoreAdjustment::route('/{record}'),
        ];
    }
}
