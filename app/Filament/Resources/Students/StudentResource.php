<?php

namespace App\Filament\Resources\Students;

use App\Filament\Resources\Students\Pages\BulkCreateStudents;
use App\Filament\Resources\Students\Pages\CreateStudent;
use App\Filament\Resources\Students\Pages\EditStudent;
use App\Filament\Resources\Students\Pages\ListStudents;
use App\Filament\Resources\Students\Pages\SelectDepartment;
use App\Filament\Resources\Students\Pages\SelectLevel;
use App\Filament\Resources\Students\Schemas\StudentForm;
use App\Filament\Resources\Students\Tables\StudentsTable;
use App\Models\Student;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class StudentResource extends Resource
{
    protected static ?string $model = Student::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUser;

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return StudentForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StudentsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('school_id', auth()->user()->school_id);
    }

    /**
     * URL of the student list for one department and level (null level = students without one).
     */
    public static function getListUrl(int $departmentId, ?string $levelCode): string
    {
        return static::getUrl('list', [
            'department' => $departmentId,
            'level' => $levelCode ?? ListStudents::NO_LEVEL,
        ]);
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
            'levels' => SelectLevel::route('/department/{department}'),
            'list' => ListStudents::route('/department/{department}/level/{level}'),
            'create' => CreateStudent::route('/create'),
            'bulk-create' => BulkCreateStudents::route('/bulk-create'),
            'edit' => EditStudent::route('/{record}/edit'),
        ];
    }
}
