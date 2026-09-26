<?php

namespace App\Filament\Resources\Departments\Schemas;

use App\Models\Department;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rules\Unique;

class DepartmentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('faculty_id')
                    ->relationship(
                        'faculty',
                        'name',
                        modifyQueryUsing: fn (Builder $query) => $query->where('school_id', auth()->user()->school_id),
                    )
                    ->required(),
                Select::make('programme_type')
                    ->label('Programme')
                    ->options(Department::PROGRAMME_TYPES)
                    ->required()
                    ->helperText('A department teaches one programme only.'),
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    // departments are unique per school and programme, not globally
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule, Get $get) => Department::scopeNameUniqueRule($rule, auth()->user()->school_id, $get('programme_type')),
                    )
                    ->validationMessages([
                        'unique' => 'A department with this name already exists for this programme.',
                    ]),
                TextInput::make('code')
                    ->maxLength(255),
                Select::make('hod_id')
                    ->label('Head of Department')
                    ->relationship(
                        'hod',
                        'name',
                        modifyQueryUsing: fn (Builder $query) => $query->where('school_id', auth()->user()->school_id),
                    ),
            ]);
    }
}
