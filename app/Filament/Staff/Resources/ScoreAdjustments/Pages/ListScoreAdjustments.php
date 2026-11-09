<?php

namespace App\Filament\Staff\Resources\ScoreAdjustments\Pages;

use App\Filament\Resources\ScoreAdjustments\Pages\ListScoreAdjustments as AdminListScoreAdjustments;
use App\Filament\Staff\Resources\ScoreAdjustments\ScoreAdjustmentResource;

class ListScoreAdjustments extends AdminListScoreAdjustments
{
    protected static string $resource = ScoreAdjustmentResource::class;
}
