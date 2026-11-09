<?php

namespace App\Filament\Resources\PromotionRuleSets;

use App\Filament\Resources\PromotionRuleSets\Pages\CreatePromotionRuleSet;
use App\Filament\Resources\PromotionRuleSets\Pages\EditPromotionRuleSet;
use App\Filament\Resources\PromotionRuleSets\Pages\ListPromotionRuleSets;
use App\Filament\Resources\PromotionRuleSets\Schemas\PromotionRuleSetForm;
use App\Filament\Resources\PromotionRuleSets\Tables\PromotionRuleSetsTable;
use App\Models\PromotionRuleSet;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class PromotionRuleSetResource extends Resource
{
    protected static ?string $model = PromotionRuleSet::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Promotion rules';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return PromotionRuleSetForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PromotionRuleSetsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('school_id', auth()->user()->school_id);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPromotionRuleSets::route('/'),
            'create' => CreatePromotionRuleSet::route('/create'),
            'edit' => EditPromotionRuleSet::route('/{record}/edit'),
        ];
    }
}
