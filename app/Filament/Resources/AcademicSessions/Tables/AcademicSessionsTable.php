<?php

namespace App\Filament\Resources\AcademicSessions\Tables;

use App\Models\AcademicSession;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AcademicSessionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('starts_on', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('academic_year')
                    ->label('Year')
                    ->placeholder('Not set')
                    ->searchable(),
                TextColumn::make('semester')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => ucfirst((string) $state)),
                TextColumn::make('starts_on')
                    ->date()
                    ->sortable(),
                TextColumn::make('ends_on')
                    ->date(),
                IconColumn::make('is_current')
                    ->label('Current')
                    ->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                // Deleting a session would also delete every registration made in it.
                DeleteAction::make()
                    ->hidden(fn (AcademicSession $record): bool => $record->courseRegistrations()->exists()),
            ]);
    }
}
