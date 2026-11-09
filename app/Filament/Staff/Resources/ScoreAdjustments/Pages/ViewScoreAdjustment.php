<?php

namespace App\Filament\Staff\Resources\ScoreAdjustments\Pages;

use App\Filament\Resources\ScoreAdjustments\Pages\ViewScoreAdjustment as AdminViewScoreAdjustment;
use App\Filament\Staff\Resources\ScoreAdjustments\ScoreAdjustmentResource;

class ViewScoreAdjustment extends AdminViewScoreAdjustment
{
    protected static string $resource = ScoreAdjustmentResource::class;
}
