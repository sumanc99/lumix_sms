<?php

namespace App\Filament\Staff\Resources\Promotions\Pages;

use App\Filament\Resources\Promotions\Pages\ViewPromotion as AdminViewPromotion;
use App\Filament\Staff\Resources\Promotions\PromotionResource;

class ViewPromotion extends AdminViewPromotion
{
    protected static string $resource = PromotionResource::class;
}
