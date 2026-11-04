<?php

namespace App\Filament\Resources\Students\Schemas;

use App\Models\Department;
use App\Models\Level;
use App\Models\Student;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;

class StudentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('department_id')
                    ->relationship(
                        'department',
                        'name',
                        modifyQueryUsing: fn (Builder $query) => $query->where('school_id', auth()->user()->school_id),
                    )
                    ->getOptionLabelFromRecordUsing(fn (Department $record): string => $record->labelWithProgramme())
                    ->required(),
                TextInput::make('matric_number')
                    ->required()
                    ->maxLength(255)
                    // unique per school + faculty + department, not globally
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule, Get $get) => Student::scopeMatricNumberRule($rule, auth()->user()->school_id, $get('department_id')),
                    )
                    ->validationMessages([
                        'unique' => 'This matric number is already used by another student in the same school, faculty and department.',
                    ]),
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->label('Email address')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                TextInput::make('password')
                    ->label('Password')
                    ->password()
                    ->revealable()
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (?string $state): bool => filled($state)),
                Select::make('level')
                    ->options(fn (): array => Level::optionsForSchool(auth()->user()->school_id)),
                Select::make('entry_level_code')
                    ->label('Entry level')
                    ->options(fn (): array => Level::optionsForSchool(auth()->user()->school_id))
                    ->helperText('The level the student was admitted into. Filled in automatically for a new student on the first level of their department\'s progression path; set it yourself for direct entry. Leave blank if not known.'),
                TextInput::make('entry_academic_year')
                    ->label('Entry academic year')
                    ->placeholder('2023/2024')
                    ->helperText('The academic year the student was admitted, written like the sessions\' academic year.')
                    ->rules([fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (filled($value) && ! Student::isAcademicYear((string) $value)) {
                            $fail('Write the academic year as two consecutive years, e.g. 2023/2024.');
                        }
                    }]),
                Select::make('academic_status')
                    ->label('Status')
                    ->options(Student::ACADEMIC_STATUSES)
                    ->default(Student::ACTIVE)
                    ->required()
                    ->selectablePlaceholder(false)
                    ->helperText('Graduated and withdrawn students are not given core courses automatically.'),
            ]);
    }
}
