<?php

namespace App\Filament\Staff\Resources\Students;

use App\Filament\Staff\Resources\Students\Pages\CreateStudent;
use App\Filament\Staff\Resources\Students\Pages\EditStudent;
use App\Filament\Staff\Resources\Students\Pages\ListStudents;
use App\Filament\Staff\Resources\Students\Schemas\StudentForm;
use App\Filament\Staff\Resources\Students\Tables\StudentsTable;
use App\Models\Student;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StudentResource extends Resource
{
    protected static ?string $model = Student::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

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

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStudents::route('/'),
            'create' => CreateStudent::route('/create'),
            'edit' => EditStudent::route('/{record}/edit'),
        ];
    }
}
