<?php

namespace App\Filament\Resources\Courses\Schemas;

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\Department;
use App\Models\Level;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;

class CourseForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('scope')
                    ->label('Course type')
                    ->options([
                        Course::SCOPE_DEPARTMENT => 'Department course',
                        Course::SCOPE_FACULTY => 'Faculty elective (shared by departments of one faculty)',
                        Course::SCOPE_SCHOOL => 'School-wide elective',
                    ])
                    ->default(Course::SCOPE_DEPARTMENT)
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Set $set) => $set('eligible_departments', [])),
                Select::make('department_id')
                    ->relationship(
                        'department',
                        'name',
                        modifyQueryUsing: fn (Builder $query) => $query->where('school_id', auth()->user()->school_id),
                    )
                    ->getOptionLabelFromRecordUsing(fn (Department $record): string => $record->labelWithProgramme())
                    ->visible(fn (Get $get): bool => $get('scope') === Course::SCOPE_DEPARTMENT)
                    ->required(fn (Get $get): bool => $get('scope') === Course::SCOPE_DEPARTMENT),
                Select::make('faculty_id')
                    ->label('Faculty')
                    ->relationship(
                        'faculty',
                        'name',
                        modifyQueryUsing: fn (Builder $query) => $query->where('school_id', auth()->user()->school_id),
                    )
                    ->live()
                    ->afterStateUpdated(fn (Set $set) => $set('eligible_departments', []))
                    ->visible(fn (Get $get): bool => $get('scope') === Course::SCOPE_FACULTY)
                    ->required(fn (Get $get): bool => $get('scope') === Course::SCOPE_FACULTY),
                Select::make('eligible_departments')
                    ->label('Eligible departments')
                    ->multiple()
                    ->preload()
                    ->searchable()
                    ->options(fn (Get $get): array => Department::query()
                        ->where('school_id', auth()->user()->school_id)
                        ->when($get('scope') === Course::SCOPE_FACULTY, fn (Builder $query) => $query->where('faculty_id', $get('faculty_id')))
                        ->orderBy('name')
                        ->get()
                        ->mapWithKeys(fn (Department $department): array => [$department->id => $department->labelWithProgramme()])
                        ->all())
                    ->visible(fn (Get $get): bool => in_array($get('scope'), [Course::SCOPE_FACULTY, Course::SCOPE_SCHOOL], true))
                    ->required(fn (Get $get): bool => $get('scope') === Course::SCOPE_FACULTY)
                    ->helperText(fn (Get $get): string => $get('scope') === Course::SCOPE_FACULTY
                        ? 'The departments of this faculty whose students may take the course.'
                        : 'Leave empty to open the course to every department in the school.'),
                Select::make('level_code')
                    ->label('Level')
                    ->options(fn (): array => Level::optionsForSchool(auth()->user()->school_id))
                    ->required(),
                Select::make('semester')
                    ->options(['first' => 'First semester', 'second' => 'Second semester'])
                    ->required(),
                TextInput::make('code')
                    ->required()
                    ->maxLength(255)
                    // course codes are unique per school (school_id + code), not globally
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule) => $rule->where('school_id', auth()->user()->school_id),
                    ),
                TextInput::make('title')
                    ->required()
                    ->maxLength(255),
                TextInput::make('credit_units')
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->maxValue(20)
                    ->default(0)
                    ->required(),
                Toggle::make('is_elective')
                    ->label('Elective')
                    ->visible(fn (Get $get): bool => $get('scope') === Course::SCOPE_DEPARTMENT)
                    ->helperText('Core courses are allocated to students automatically; electives are chosen by the student.'),
                Toggle::make('is_cbt')
                    ->label('Uses CBT'),
                Select::make('lecturers')
                    ->label('Lecturers (current session)')
                    ->multiple()
                    ->preload()
                    ->searchable()
                    ->options(fn (): array => User::query()
                        ->where('school_id', auth()->user()->school_id)
                        ->whereHas('roles', fn (Builder $roles) => $roles->where('name', 'Lecturer'))
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->visible(fn (): bool => AcademicSession::currentFor(auth()->user()->school_id) !== null)
                    ->helperText('Saved for the current session; earlier sessions keep their own lecturers.'),
            ]);
    }
}
