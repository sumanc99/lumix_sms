<?php

namespace App\Filament\Student\Resources\Courses;

use App\Filament\Student\Resources\Courses\Pages\ListCourses;
use App\Filament\Student\Resources\Courses\Pages\ViewCourse;
use App\Filament\Student\Resources\Courses\Schemas\CourseInfolist;
use App\Filament\Student\Resources\Courses\Tables\CoursesTable;
use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Student;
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
     * for in the current academic year are ever returned - not the whole
     * school's course catalog, not a past year's, and never another
     * student's courses. Past years are reached through the "download a
     * previous session" action instead of this list.
     */
    public static function getEloquentQuery(): Builder
    {
        $student = auth()->user();
        $sessionIds = static::currentAcademicYearSessionIds($student);

        return parent::getEloquentQuery()
            ->whereHas(
                'registrations',
                fn (Builder $registrations) => $registrations
                    ->where('student_id', $student->id)
                    ->where('status', 'approved')
                    ->whereIn('academic_session_id', $sessionIds),
            );
    }

    /**
     * @return array<int, int>
     */
    public static function currentAcademicYearSessionIds(Student $student): array
    {
        $current = AcademicSession::currentFor($student->school_id);

        if (! $current) {
            return [];
        }

        return collect([$current, $current->siblingSemester()])->filter()->pluck('id')->all();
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
