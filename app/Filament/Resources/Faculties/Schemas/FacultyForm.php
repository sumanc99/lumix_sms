<?php

namespace App\Filament\Resources\Faculties\Schemas;

use App\Models\Faculty;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class FacultyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('programme_type')
                    ->label('Programme')
                    ->options(Faculty::PROGRAMME_TYPES)
                    ->required()
                    ->helperText('A faculty teaches one programme section only.'),
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    // faculties are unique per school and programme, not globally
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule, Get $get) => Faculty::scopeNameUniqueRule($rule, auth()->user()->school_id, $get('programme_type')),
                    )
                    ->validationMessages([
                        'unique' => 'A faculty with this name already exists for this programme.',
                    ]),
            ]);
    }
}
