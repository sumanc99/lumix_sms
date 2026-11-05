<?php

namespace App\Filament\Staff\Resources\OpeningBalances\Pages;

use App\Filament\Resources\OpeningBalances\Pages\ViewOpeningBalance as AdminViewOpeningBalance;
use App\Filament\Staff\Resources\OpeningBalances\OpeningBalanceResource;

class ViewOpeningBalance extends AdminViewOpeningBalance
{
    protected static string $resource = OpeningBalanceResource::class;
}
