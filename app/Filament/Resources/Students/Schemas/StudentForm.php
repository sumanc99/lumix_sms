<?php

namespace App\Filament\Resources\Students\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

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
                    ->required(),
                TextInput::make('matric_number')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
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
                    ->options([
                        '100L' => '100 Level',
                        '200L' => '200 Level',
                        '300L' => '300 Level',
                        '400L' => '400 Level',
                        '500L' => '500 Level',
                    ]),
            ]);
    }
}
