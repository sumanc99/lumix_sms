<?php

namespace App\Filament\Resources\GradingSchemes\Tables;

use App\Actions\Results\GradingSchemeTemplates;
use App\Models\GradingScheme;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class GradingSchemesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('bands')->with('confirmer'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->description(fn (GradingScheme $record): ?string => $record->template_key ? 'From template: '.(GradingSchemeTemplates::options()[$record->template_key] ?? $record->template_key) : null),
                TextColumn::make('course_total_score')
                    ->label('Course total')
                    ->numeric(decimalPlaces: 0),
                TextColumn::make('max_grade_point')
                    ->label('Max grade point'),
                TextColumn::make('bands_count')
                    ->label('Bands'),
                TextColumn::make('confirmed_at')
                    ->label('Values')
                    ->badge()
                    ->state(fn (GradingScheme $record): string => $record->isConfirmed() ? 'Confirmed' : 'Not confirmed')
                    ->color(fn (string $state): string => $state === 'Confirmed' ? 'success' : 'warning')
                    ->tooltip(fn (GradingScheme $record): ?string => $record->isConfirmed() ? 'By '.($record->confirmer?->name ?? 'a former user').' on '.$record->confirmed_at->format('j M Y') : null),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
