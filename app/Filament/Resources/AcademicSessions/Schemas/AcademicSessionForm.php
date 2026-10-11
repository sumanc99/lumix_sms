<?php

namespace App\Filament\Resources\AcademicSessions\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class AcademicSessionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->placeholder('2025/2026 - First Semester')
                    // session names are unique per school (school_id + name), not globally
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule) => $rule->where('school_id', auth()->user()->school_id),
                    ),
                TextInput::make('academic_year')
                    ->required()
                    ->maxLength(255)
                    ->placeholder('2025/2026')
                    ->helperText('Links this session to its other-semester sibling (e.g. both halves of "2025/2026"), so core courses can be assigned into both at once.')
                    // one session per school, year and semester, not globally
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule, Get $get) => $rule
                            ->where('school_id', auth()->user()->school_id)
                            ->where('semester', $get('semester')),
                    )
                    ->validationMessages([
                        'unique' => 'This school already has a session for this academic year and semester.',
                    ]),
                Select::make('semester')
                    ->options(['first' => 'First semester', 'second' => 'Second semester'])
                    ->required()
                    ->helperText('One session is one semester. Courses are matched to it by this value.'),
                DatePicker::make('starts_on'),
                DatePicker::make('ends_on')
                    ->afterOrEqual('starts_on'),
                Toggle::make('is_current')
                    ->label('Current session')
                    ->helperText('Students register for the current session. Setting this replaces the previous current session.'),
            ]);
    }
}
