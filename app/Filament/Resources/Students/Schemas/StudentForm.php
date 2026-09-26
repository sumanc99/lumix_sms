<?php

namespace App\Filament\Resources\Students\Schemas;

use App\Models\Department;
use App\Models\Level;
use App\Models\Student;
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
            ]);
    }
}
