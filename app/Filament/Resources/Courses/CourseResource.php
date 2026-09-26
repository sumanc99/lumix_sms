<?php

namespace App\Filament\Resources\Courses;

use App\Filament\Resources\Concerns\DrillDown\CourseDrillDownSource;
use App\Filament\Resources\Concerns\DrillDown\DrillDownSource;
use App\Filament\Resources\Concerns\DrillDown\HasSharedElectives;
use App\Filament\Resources\Courses\Pages\BulkCreateCourses;
use App\Filament\Resources\Courses\Pages\CreateCourse;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\Courses\Pages\ListCourses;
use App\Filament\Resources\Courses\Pages\ListFacultyElectives;
use App\Filament\Resources\Courses\Pages\ListSchoolElectives;
use App\Filament\Resources\Courses\Pages\SelectDepartment;
use App\Filament\Resources\Courses\Pages\SelectFaculty;
use App\Filament\Resources\Courses\Pages\SelectLevel;
use App\Filament\Resources\Courses\Schemas\CourseForm;
use App\Filament\Resources\Courses\Tables\CoursesTable;
use App\Models\Course;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CourseResource extends Resource
{
    use HasSharedElectives;

    protected static ?string $model = Course::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?int $navigationSort = 6;

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return CourseForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CoursesTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('school_id', auth()->user()->school_id);
    }

    public static function getDrillDownSource(): DrillDownSource
    {
        return new CourseDrillDownSource(static::getEloquentQuery());
    }

    public static function getDrillDownUnit(): string
    {
        return 'Course';
    }

    public static function getDrillDownEmptyMessage(): string
    {
        return 'No courses have been added yet. Use “New course” to add the first one.';
    }

    public static function getDrillDownHeaderActions(): array
    {
        return [
            Action::make('create')
                ->label('New course')
                ->url(fn (): string => static::getUrl('create')),
            Action::make('bulkCreate')
                ->label('Add in bulk')
                ->url(fn (): string => static::getUrl('bulk-create')),
        ];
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
            'index' => SelectFaculty::route('/'),
            'departments' => SelectDepartment::route('/faculty/{faculty}'),
            'levels' => SelectLevel::route('/department/{department}'),
            'list' => ListCourses::route('/department/{department}/level/{level}'),
            'faculty-electives' => ListFacultyElectives::route('/electives/faculty/{faculty}'),
            'school-electives' => ListSchoolElectives::route('/electives/school'),
            'create' => CreateCourse::route('/create'),
            'bulk-create' => BulkCreateCourses::route('/bulk-create'),
            'edit' => EditCourse::route('/{record}/edit'),
        ];
    }
}
