<?php

namespace App\Filament\Resources\Levels\Schemas;

use App\Models\Level;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class LevelForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->helperText('Shown to users, e.g. "100 Level".')
                    // levels are unique per school (school_id + name), not globally
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule) => $rule->where('school_id', auth()->user()->school_id),
                    ),
                TextInput::make('code')
                    ->required()
                    ->maxLength(20)
                    ->alphaDash()
                    // students store this value, so it cannot change once the level exists
                    ->disabledOn('edit')
                    ->helperText('Short value saved on each student, e.g. "100L". Cannot be changed later.')
                    // levels are unique per school (school_id + code), not globally
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule) => $rule->where('school_id', auth()->user()->school_id),
                    ),
                Select::make('programme_type')
                    ->label('Programme type')
                    ->options(Level::PROGRAMME_TYPES)
                    ->required()
                    // once students, courses or registrations use the level, its type is fixed
                    ->disabled(fn (?Level $record): bool => $record !== null && filled($record->programme_type) && $record->isInUse())
                    ->helperText(fn (?Level $record): string => $record !== null && filled($record->programme_type) && $record->isInUse()
                        ? Level::PROGRAMME_TYPE_IN_USE_MESSAGE
                        : 'Degree and Diploma levels are kept apart: a student only takes carryover courses from levels of their own programme.'),
                TextInput::make('sort_order')
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->default(0)
                    ->required()
                    ->helperText('Lower numbers appear first.'),
            ]);
    }
}
