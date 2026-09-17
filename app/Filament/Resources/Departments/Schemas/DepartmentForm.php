<?php

namespace App\Filament\Resources\Departments\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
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
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    // departments are unique per school (school_id + name), not globally
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule) => $rule->where('school_id', auth()->user()->school_id),
                    ),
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
