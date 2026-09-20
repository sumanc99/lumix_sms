<?php

namespace App\Filament\Staff\Resources\Courses;

use App\Filament\Resources\Concerns\DrillDown\CourseDrillDownSource;
use App\Filament\Resources\Concerns\DrillDown\DrillDownSource;
use App\Filament\Resources\Concerns\DrillDown\HasSharedElectives;
use App\Filament\Staff\Resources\Courses\Pages\ListCourses;
use App\Filament\Staff\Resources\Courses\Pages\ListFacultyElectives;
use App\Filament\Staff\Resources\Courses\Pages\ListSchoolElectives;
use App\Filament\Staff\Resources\Courses\Pages\SelectDepartment;
use App\Filament\Staff\Resources\Courses\Pages\SelectFaculty;
use App\Filament\Staff\Resources\Courses\Pages\SelectLevel;
use App\Filament\Staff\Resources\Courses\Pages\ViewCourse;
use App\Filament\Staff\Resources\Courses\RelationManagers\AssessmentsRelationManager;
use App\Filament\Staff\Resources\Courses\Schemas\CourseInfolist;
use App\Filament\Staff\Resources\Courses\Tables\CoursesTable;
use App\Models\Course;
use BackedEnum;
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

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'title';

    public static function infolist(Schema $schema): Schema
    {
        return CourseInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CoursesTable::configure($table);
    }

    /**
     * Only HOD, Lecturer and Exam Officer ever reach this resource (the
     * staff panel is gated to those three roles).
     */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        $query = parent::getEloquentQuery()->where('school_id', $user->school_id);

        $hasScope = false;

        $query->where(function (Builder $scoped) use ($user, &$hasScope) {
            if ($user->isLecturer()) {
                $scoped->orWhereHas(
                    'lecturers',
                    fn (Builder $lecturers) => $lecturers->where('users.id', $user->id),
                );
                $hasScope = true;
            }

            if ($user->isHod() && $user->hasPermissionTo('view_courses') && $user->department_id !== null) {
                $scoped->orWhere('department_id', $user->department_id)
                    ->orWhere(fn (Builder $shared) => $shared->whereNull('department_id')->availableToDepartment($user->department_id));
                $hasScope = true;
            }

            if ($user->isExamOfficer() && $user->hasPermissionTo('view_courses')) {
                $scoped->orWhereRaw('1 = 1');
                $hasScope = true;
            }
        });

        if (! $hasScope) {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    public static function getDrillDownSource(): DrillDownSource
    {
        return new CourseDrillDownSource(static::getEloquentQuery(), auth()->user()->getSingleDepartmentId());
    }

    public static function getDrillDownUnit(): string
    {
        return 'Course';
    }

    public static function getDrillDownEmptyMessage(): string
    {
        return 'There are no courses to show yet.';
    }

    public static function getRelations(): array
    {
        return [
            AssessmentsRelationManager::class,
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
            'view' => ViewCourse::route('/{record}'),
        ];
    }
}
