<?php

namespace App\Filament\Staff\Resources\Students;

use App\Actions\GenerateStudentListPdf;
use App\Filament\Staff\Resources\Students\Pages\CreateStudent;
use App\Filament\Staff\Resources\Students\Pages\EditStudent;
use App\Filament\Staff\Resources\Students\Pages\ListStudents;
use App\Filament\Staff\Resources\Students\Pages\SelectDepartment;
use App\Filament\Staff\Resources\Students\Pages\SelectLevel;
use App\Filament\Staff\Resources\Students\Schemas\StudentForm;
use App\Filament\Staff\Resources\Students\Tables\StudentsTable;
use App\Models\AcademicSession;
use App\Models\CourseRegistrationSubmission;
use App\Models\Department;
use App\Models\Level;
use App\Models\Student;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class StudentResource extends Resource
{
    protected static ?string $model = Student::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUser;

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

    /**
     * Mirrors StudentPolicy::isWithinScope() - only HOD, Lecturer and Exam
     * Officer ever reach this resource (the staff panel is gated to those
     * three roles). Exam Officer sees the whole school, HOD is limited to
     * their own department, and Lecturer is limited to students with an
     * approved registration on a course they teach. This is what actually
     * keeps the index table, and record resolution for the edit route,
     * scoped - the policy is what stops a direct URL to an out-of-scope
     * record even if this query were ever misconfigured.
     */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        $query = parent::getEloquentQuery()->where('school_id', $user->school_id);

        if ($user->isExamOfficer()) {
            return $query;
        }

        $hasScope = false;

        $query->where(function (Builder $scoped) use ($user, &$hasScope) {
            if ($user->isHod() && $user->department_id !== null) {
                $scoped->orWhere('department_id', $user->department_id);
                $hasScope = true;
            }

            if ($user->isLecturer()) {
                $courseIds = $user->coursesTaught()->pluck('courses.id');

                $scoped->orWhereHas('courseRegistrations', function (Builder $registrations) use ($courseIds) {
                    $registrations->where('status', 'approved')->whereIn('course_id', $courseIds);
                });
                $hasScope = true;
            }
        });

        if (! $hasScope) {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    /**
     * The one department an HOD works in, or null for staff who span
     * departments (Exam Officer, Lecturer) - those pick a department first.
     */
    public static function getFixedDepartmentId(): ?int
    {
        return auth()->user()->getSingleDepartmentId();
    }

    /**
     * A department of the user's school that has students this user may see
     * (an HOD's own department is always allowed), otherwise a 404.
     */
    public static function resolveDepartment(int|string $id): Department
    {
        $department = Department::query()
            ->where('school_id', auth()->user()->school_id)
            ->findOrFail($id);

        abort_unless(
            $department->getKey() === auth()->user()->department_id
                || static::getEloquentQuery()->where('department_id', $department->getKey())->exists(),
            404,
        );

        return $department;
    }

    /**
     * Visible students per level for one department (only levels that have students).
     *
     * @return Collection<int, array{code: string|null, label: string, count: int}>
     */
    public static function getLevelCounts(int $departmentId): Collection
    {
        $counts = static::getEloquentQuery()
            ->where('department_id', $departmentId)
            ->reorder()
            ->selectRaw('level, count(*) as total')
            ->groupBy('level')
            ->pluck('total', 'level');

        $rows = collect(Level::optionsForSchool(auth()->user()->school_id))
            ->map(fn (string $label, string $code): array => ['code' => $code, 'label' => $label, 'count' => (int) ($counts[$code] ?? 0)]);

        foreach ($counts->except(array_merge($rows->keys()->all(), [''])) as $code => $total) {
            $rows->put((string) $code, ['code' => (string) $code, 'label' => (string) $code, 'count' => (int) $total]);
        }

        if (($counts[''] ?? 0) > 0) {
            $rows->put('', ['code' => null, 'label' => 'No level set', 'count' => (int) $counts['']]);
        }

        return $rows->filter(fn (array $row): bool => $row['count'] > 0)->values();
    }

    /**
     * URL of the student list for one department and level (null level = students without one).
     */
    public static function getListUrl(int $departmentId, ?string $levelCode): string
    {
        return static::getUrl('list', [
            'department' => $departmentId,
            'level' => $levelCode ?: ListStudents::NO_LEVEL,
        ]);
    }

    /**
     * HOD action: give the students of their own department (optionally one
     * level) their core courses for the current session. Authorised again on
     * the server, not just hidden in the UI.
     */
    public static function makeAllocateAction(int $departmentId, ?string $levelCode = null): Action
    {
        return Action::make('allocateCourses')
            ->label('Allocate core courses')
            ->icon(Heroicon::OutlinedClipboardDocumentList)
            ->visible(fn (): bool => static::getFixedDepartmentId() === $departmentId)
            ->requiresConfirmation()
            ->modalDescription('Adds each student\'s core courses to their draft course list for the current session. Lists already submitted or approved are not changed.')
            ->action(function () use ($departmentId, $levelCode): void {
                abort_unless(static::getFixedDepartmentId() === $departmentId, 403);

                $user = auth()->user();
                $session = AcademicSession::currentFor($user->school_id);

                if (! $session) {
                    Notification::make()->warning()->title('No current academic session')->body('Ask your school admin to mark a session as current.')->send();

                    return;
                }

                $result = CourseRegistrationSubmission::allocateForDepartment(
                    static::resolveDepartment($departmentId),
                    $session,
                    $levelCode,
                );

                Notification::make()->success()
                    ->title("{$result['courses']} course(s) allocated to {$result['students']} student(s)")
                    ->send();
            });
    }

    /**
     * HOD action: download a PDF of the students in their own department at
     * one level. Authorised again on the server, and the list is built from
     * this resource's scoped query, so it can only ever contain the HOD's own
     * department (and school) at the chosen level.
     */
    public static function makePrintListAction(int $departmentId, string $levelCode): Action
    {
        return Action::make('printStudentList')
            ->label('Print student list')
            ->icon(Heroicon::OutlinedPrinter)
            ->visible(fn (): bool => static::getFixedDepartmentId() === $departmentId)
            ->action(function () use ($departmentId, $levelCode) {
                abort_unless(static::getFixedDepartmentId() === $departmentId, 403);

                $department = static::resolveDepartment($departmentId);
                $levelName = Level::optionsForSchool($department->school_id)[$levelCode] ?? $levelCode;

                $students = static::getEloquentQuery()
                    ->where('department_id', $department->getKey())
                    ->where('level', $levelCode);

                if (! (clone $students)->exists()) {
                    Notification::make()->warning()->title('There are no students in this level to print.')->send();

                    return null;
                }

                $pdf = app(GenerateStudentListPdf::class)->handle($students, $department, $levelName);

                return response()->streamDownload(
                    fn () => print $pdf->output(),
                    GenerateStudentListPdf::fileName($department, $levelName),
                    ['Content-Type' => 'application/pdf'],
                );
            });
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
            'edit' => EditStudent::route('/{record}/edit'),
        ];
    }
}
