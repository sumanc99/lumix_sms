<?php

namespace App\Filament\Lumix\Resources\Users;

use App\Filament\Lumix\Resources\Users\Pages\CreateUser;
use App\Filament\Lumix\Resources\Users\Pages\EditUser;
use App\Filament\Lumix\Resources\Users\Pages\ListUsers;
use App\Filament\Lumix\Resources\Users\Schemas\UserForm;
use App\Filament\Lumix\Resources\Users\Tables\UsersTable;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'School Admins';

    protected static ?string $modelLabel = 'school admin';

    protected static ?string $pluralModelLabel = 'school admins';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getEloquentQuery(): Builder
    {
        // The Lumix panel is Super Admin only, and it exists to manage school
        // Admins specifically - staff with other roles (HOD, Lecturer, etc.)
        // are managed elsewhere and should not show up here.
        return parent::getEloquentQuery()
            ->whereHas('roles', fn (Builder $query) => $query->where('name', 'Admin'));
    }

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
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
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
