<?php

namespace App\Filament\Staff\Resources\OpeningBalances;

use App\Filament\Resources\OpeningBalances\OpeningBalanceResource as AdminOpeningBalanceResource;
use App\Filament\Staff\Resources\OpeningBalances\Pages\ListOpeningBalances;
use App\Filament\Staff\Resources\OpeningBalances\Pages\ViewOpeningBalance;

/**
 * The Admin's opening balances list and view, for the Exam Officer to look
 * at: the policy hides every import and change action from them.
 */
class OpeningBalanceResource extends AdminOpeningBalanceResource
{
    protected static ?int $navigationSort = 21;

    public static function getPages(): array
    {
        return [
            'index' => ListOpeningBalances::route('/'),
            'view' => ViewOpeningBalance::route('/{record}'),
        ];
    }
}
