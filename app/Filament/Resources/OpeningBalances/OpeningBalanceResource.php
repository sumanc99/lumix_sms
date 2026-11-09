<?php

namespace App\Filament\Resources\OpeningBalances;

use App\Filament\Resources\OpeningBalances\Pages\ListOpeningBalances;
use App\Filament\Resources\OpeningBalances\Pages\ViewOpeningBalance;
use App\Filament\Resources\OpeningBalances\Schemas\OpeningBalanceInfolist;
use App\Filament\Resources\OpeningBalances\Tables\OpeningBalancesTable;
use App\Models\OpeningBalance;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class OpeningBalanceResource extends Resource
{
    protected static ?string $model = OpeningBalance::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|UnitEnum|null $navigationGroup = 'Results';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Opening balances';

    public static function infolist(Schema $schema): Schema
    {
        return OpeningBalanceInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OpeningBalancesTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('school_id', auth()->user()->school_id);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOpeningBalances::route('/'),
            'view' => ViewOpeningBalance::route('/{record}'),
        ];
    }
}
