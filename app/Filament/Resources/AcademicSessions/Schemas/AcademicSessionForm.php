<?php

namespace App\Filament\Resources\AcademicSessions\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
