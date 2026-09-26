<?php

namespace App\Filament\Student\Resources\Courses;

use App\Filament\Student\Resources\Courses\Pages\ListCourses;
use App\Filament\Student\Resources\Courses\Pages\ViewCourse;
use App\Filament\Student\Resources\Courses\Schemas\CourseInfolist;
use App\Filament\Student\Resources\Courses\Tables\CoursesTable;
use App\Models\Course;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CourseResource extends Resource
{
    protected static ?string $model = Course::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $navigationLabel = 'My Courses';

    protected static ?string $modelLabel = 'course';

    // hidden from the sidebar for now: the student panel shows only CBT Tests.
    // Still reachable directly and fully functional - nothing here is removed.
    protected static bool $shouldRegisterNavigation = false;

    public static function infolist(Schema $schema): Schema
    {
        return CourseInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CoursesTable::configure($table);
    }

    /**
     * Only this panel is reachable by a Student (their guard rejects any
     * other panel), and only courses they have an approved registration
     * for are ever returned - not the whole school's course catalog, and
     * never another student's courses.
     */
    public static function getEloquentQuery(): Builder
    {
        $student = auth()->user();

        return parent::getEloquentQuery()
            ->whereHas(
                'registrations',
                fn (Builder $registrations) => $registrations
                    ->where('student_id', $student->id)
                    ->where('status', 'approved'),
            );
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
            'index' => ListCourses::route('/'),
            'view' => ViewCourse::route('/{record}'),
        ];
    }
}
