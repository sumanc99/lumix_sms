<?php

namespace App\Filament\Resources\Levels\Schemas;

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
