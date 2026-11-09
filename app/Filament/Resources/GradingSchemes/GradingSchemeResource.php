<?php

namespace App\Filament\Resources\GradingSchemes;

use App\Filament\Resources\GradingSchemes\Pages\CreateGradingScheme;
use App\Filament\Resources\GradingSchemes\Pages\EditGradingScheme;
use App\Filament\Resources\GradingSchemes\Pages\ListGradingSchemes;
use App\Filament\Resources\GradingSchemes\Schemas\GradingSchemeForm;
use App\Filament\Resources\GradingSchemes\Tables\GradingSchemesTable;
use App\Models\GradingScheme;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class GradingSchemeResource extends Resource
{
    protected static ?string $model = GradingScheme::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return GradingSchemeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return GradingSchemesTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('school_id', auth()->user()->school_id);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGradingSchemes::route('/'),
            'create' => CreateGradingScheme::route('/create'),
            'edit' => EditGradingScheme::route('/{record}/edit'),
        ];
    }
}
