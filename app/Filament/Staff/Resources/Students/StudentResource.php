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

    /**
     * Mirrors StudentPolicy::isWithinScope() - only Admin and Exam Officer
     * ever reach this resource (the staff panel is gated to those two
     * roles), and both see every student of their own school unconditionally.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('school_id', auth()->user()->school_id);
    }

    /**
     * A department of the user's school, otherwise a 404. Both roles here
     * see the whole school, so any department of it is navigable.
     */
    public static function resolveDepartment(int|string $id): Department
    {
        return Department::query()
            ->where('school_id', auth()->user()->school_id)
            ->findOrFail($id);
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
     * Gives the students of a department (optionally one level) their core
     * courses for the current session. The department is resolved against
     * the user's own school (resolveDepartment() 404s otherwise), so this is
     * safe for any department an Admin or Exam Officer can reach.
     */
    public static function makeAllocateAction(int $departmentId, ?string $levelCode = null): Action
    {
        return Action::make('allocateCourses')
            ->label('Allocate core courses')
            ->icon(Heroicon::OutlinedClipboardDocumentList)
            ->requiresConfirmation()
            ->modalDescription('Adds each student\'s core courses to their draft course list for the current session. Lists already submitted or approved are not changed.')
            ->action(function () use ($departmentId, $levelCode): void {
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
     * Downloads a PDF of the students in one department at one level. The
     * list is built from this resource's scoped query, so it can only ever
     * contain students of the user's own school.
     */
    public static function makePrintListAction(int $departmentId, string $levelCode): Action
    {
        return Action::make('printStudentList')
            ->label('Print student list')
            ->icon(Heroicon::OutlinedPrinter)
            ->action(function () use ($departmentId, $levelCode) {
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
