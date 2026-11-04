<?php

namespace App\Filament\Resources\ProgressionPaths\Tables;

use App\Models\Level;
use App\Models\ProgressionPath;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProgressionPathsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('departments'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('programme_type')
                    ->label('Programme')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Level::PROGRAMME_TYPES[$state] ?? $state)
                    ->color(fn (string $state): string => $state === 'degree' ? 'info' : 'warning'),
                TextColumn::make('levels')
                    ->label('Levels')
                    ->state(fn (ProgressionPath $record): string => $record->summary()),
                TextColumn::make('departments_count')
                    ->label('Departments'),
            ])
            ->recordActions([
                EditAction::make(),
                // the policy refuses a path departments still follow; show why instead of hiding it
                DeleteAction::make()
                    ->authorizationTooltip(),
            ]);
    }
}
