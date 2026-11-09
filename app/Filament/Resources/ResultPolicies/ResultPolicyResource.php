<?php

namespace App\Filament\Resources\ResultPolicies;

use App\Filament\Resources\ResultPolicies\Pages\CreateResultPolicy;
use App\Filament\Resources\ResultPolicies\Pages\ListResultPolicies;
use App\Filament\Resources\ResultPolicies\Pages\ViewResultPolicy;
use App\Filament\Resources\ResultPolicies\RelationManagers\VersionsRelationManager;
use App\Filament\Resources\ResultPolicies\Schemas\ResultPolicyForm;
use App\Filament\Resources\ResultPolicies\Tables\ResultPoliciesTable;
use App\Models\ResultPolicy;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class ResultPolicyResource extends Resource
{
    protected static ?string $model = ResultPolicy::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Result policies';

    public static function getRecordTitle(?Model $record): string
    {
        return $record instanceof ResultPolicy ? $record->scopeLabel().' policy' : 'Result policy';
    }

    public static function form(Schema $schema): Schema
    {
        return ResultPolicyForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ResultPoliciesTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('school_id', auth()->user()->school_id);
    }

    public static function getRelations(): array
    {
        return [
            VersionsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListResultPolicies::route('/'),
            'create' => CreateResultPolicy::route('/create'),
            'view' => ViewResultPolicy::route('/{record}'),
        ];
    }
}
