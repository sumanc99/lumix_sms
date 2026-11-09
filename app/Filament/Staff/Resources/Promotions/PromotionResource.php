<?php

namespace App\Filament\Staff\Resources\Promotions;

use App\Filament\Resources\Promotions\PromotionResource as AdminPromotionResource;
use App\Filament\Staff\Resources\Promotions\Pages\ListPromotions;
use App\Filament\Staff\Resources\Promotions\Pages\ViewPromotion;

/**
 * The same promotions screens in the staff panel: the Exam Officer works out,
 * decides and applies promotions too.
 */
class PromotionResource extends AdminPromotionResource
{
    public static function getPages(): array
    {
        return [
            'index' => ListPromotions::route('/'),
            'view' => ViewPromotion::route('/{record}'),
        ];
    }
}
