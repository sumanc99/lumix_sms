<?php

namespace App\Filament\Staff\Resources\OpeningBalances\Pages;

use App\Filament\Resources\OpeningBalances\Pages\ListOpeningBalances as AdminListOpeningBalances;
use App\Filament\Staff\Resources\OpeningBalances\OpeningBalanceResource;

class ListOpeningBalances extends AdminListOpeningBalances
{
    protected static string $resource = OpeningBalanceResource::class;
}
