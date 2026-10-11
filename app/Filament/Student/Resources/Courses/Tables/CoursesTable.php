<?php

namespace App\Filament\Student\Resources\Courses\Tables;

use App\Models\Course;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CoursesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('title')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('department.name')
                    ->label('Department')
                    ->formatStateUsing(fn (Course $record): ?string => $record->department?->labelWithProgramme())
                    ->sortable(),
                TextColumn::make('semester')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => ucfirst((string) $state)),
                TextColumn::make('credit_units')
                    ->label('Units')
                    ->sortable(),
                // IconColumn::make('is_cbt')
                //     ->label('CBT')
                //     ->boolean(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
