<?php

namespace App\Filament\Staff\Resources\Promotions\Pages;

use App\Filament\Resources\Promotions\Pages\ListPromotions as AdminListPromotions;
use App\Filament\Staff\Resources\Promotions\PromotionResource;

class ListPromotions extends AdminListPromotions
{
    protected static string $resource = PromotionResource::class;
}
