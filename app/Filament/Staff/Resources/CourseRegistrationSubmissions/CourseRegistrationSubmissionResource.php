<?php

namespace App\Filament\Staff\Resources\CourseRegistrationSubmissions;

use App\Filament\Resources\Concerns\DrillDown\DrillDownSource;
use App\Filament\Resources\Concerns\DrillDown\ProvidesDrillDown;
use App\Filament\Resources\Concerns\DrillDown\RegistrationDrillDownSource;
use App\Filament\Staff\Resources\CourseRegistrationSubmissions\Pages\ListCourseRegistrationSubmissions;
use App\Filament\Staff\Resources\CourseRegistrationSubmissions\Pages\ReviewCourseRegistration;
use App\Filament\Staff\Resources\CourseRegistrationSubmissions\Pages\SelectDepartment;
use App\Filament\Staff\Resources\CourseRegistrationSubmissions\Pages\SelectFaculty;
use App\Filament\Staff\Resources\CourseRegistrationSubmissions\Pages\SelectLevel;
use App\Filament\Staff\Resources\CourseRegistrationSubmissions\Tables\CourseRegistrationSubmissionsTable;
use App\Models\CourseRegistration;
use App\Models\CourseRegistrationSubmission;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * The Exam Officer's view of course lists, drilled down
 * Faculty -> Department -> Level -> Students -> Course registration. Mirrors
 * the Admin's own copy of this resource - both the School Admin and the Exam
 * Officer review and approve course lists for their whole school.
 */
class CourseRegistrationSubmissionResource extends Resource
{
    use ProvidesDrillDown;

    protected static ?string $model = CourseRegistrationSubmission::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $navigationLabel = 'Course Approvals';

    protected static ?string $modelLabel = 'course list';

    protected static string|UnitEnum|null $navigationGroup = 'Registration';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return CourseRegistrationSubmissionsTable::configure($table, static::class);
    }

    /**
     * Which lists this user may ever see (submitted, approved or rejected; a
     * draft is not the reviewer's concern yet).
     */
    public static function getScopedQuery(): Builder
    {
        $user = auth()->user();

        return CourseRegistrationSubmission::query()
            ->whereHas('student', fn (Builder $students) => $students
                ->where('school_id', $user->school_id))
            ->where('status', '!=', CourseRegistrationSubmission::DRAFT);
    }

    public static function getEloquentQuery(): Builder
    {
        return static::getScopedQuery()
            ->with(['student.department', 'student.faculty', 'academicSession'])
            ->addSelect(['registrations_count' => CourseRegistration::query()
                ->selectRaw('count(*)')
                ->whereColumn('course_registrations.student_id', 'course_registration_submissions.student_id')
                ->whereColumn('course_registrations.academic_session_id', 'course_registration_submissions.academic_session_id'),
            ]);
    }

    public static function getDrillDownSource(): DrillDownSource
    {
        return new RegistrationDrillDownSource(static::getScopedQuery());
    }

    public static function getDrillDownUnit(): string
    {
        return 'Course list';
    }

    public static function getDrillDownBadge(int $attention): ?string
    {
        return $attention > 0 ? "{$attention} awaiting approval" : null;
    }

    public static function getDrillDownEmptyMessage(): string
    {
        return 'No course lists have been submitted yet.';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => SelectFaculty::route('/'),
            'departments' => SelectDepartment::route('/faculty/{faculty}'),
            'levels' => SelectLevel::route('/department/{department}'),
            'list' => ListCourseRegistrationSubmissions::route('/department/{department}/level/{level}'),
            'review' => ReviewCourseRegistration::route('/review/{record}'),
        ];
    }
}
