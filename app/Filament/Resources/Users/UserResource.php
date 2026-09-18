<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\BulkCreateUsers;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Pages\SelectDepartment;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\Tables\UsersTable;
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

    protected static ?string $navigationLabel = 'Staffs';

    protected static ?string $modelLabel = 'staff';

    protected static ?string $pluralModelLabel = 'staffs';

    protected static ?int $navigationSort = 4;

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
        return parent::getEloquentQuery()
            ->where('school_id', auth()->user()->school_id)
            ->whereDoesntHave('roles', fn (Builder $query) => $query->where('name', 'Super Admin'));
    }

    /**
     * URL of the staff list for one department (null = staff without a department).
     */
    public static function getListUrl(?int $departmentId): string
    {
        return static::getUrl('list', ['department' => $departmentId ?? ListUsers::NO_DEPARTMENT]);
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
            'index' => SelectDepartment::route('/'),
            'list' => ListUsers::route('/department/{department}'),
            'create' => CreateUser::route('/create'),
            'bulk-create' => BulkCreateUsers::route('/bulk-create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
