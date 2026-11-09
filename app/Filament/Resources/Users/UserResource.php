<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\BulkCreateUsers;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Staffs';

    protected static ?string $modelLabel = 'staff';

    protected static ?string $pluralModelLabel = 'staffs';

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        // Super Admin belongs to no school, so scoping by school_id already excludes them.
        return parent::getEloquentQuery()
            ->where('school_id', auth()->user()->school_id);
    }

    /**
     * URL of the staff list - every Exam Officer is school-wide, so there is
     * no further grouping to pick from.
     */
    public static function getListUrl(): string
    {
        return static::getUrl('index');
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'bulk-create' => BulkCreateUsers::route('/bulk-create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
