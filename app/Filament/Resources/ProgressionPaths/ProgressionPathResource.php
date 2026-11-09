<?php

namespace App\Filament\Resources\ProgressionPaths;

use App\Filament\Resources\ProgressionPaths\Pages\CreateProgressionPath;
use App\Filament\Resources\ProgressionPaths\Pages\EditProgressionPath;
use App\Filament\Resources\ProgressionPaths\Pages\ListProgressionPaths;
use App\Filament\Resources\ProgressionPaths\Schemas\ProgressionPathForm;
use App\Filament\Resources\ProgressionPaths\Tables\ProgressionPathsTable;
use App\Models\ProgressionPath;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ProgressionPathResource extends Resource
{
    protected static ?string $model = ProgressionPath::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Academic Structure';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Progression paths';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return ProgressionPathForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProgressionPathsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('school_id', auth()->user()->school_id);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProgressionPaths::route('/'),
            'create' => CreateProgressionPath::route('/create'),
            'edit' => EditProgressionPath::route('/{record}/edit'),
        ];
    }
}
