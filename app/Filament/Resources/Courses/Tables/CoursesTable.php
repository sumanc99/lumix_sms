<?php

namespace App\Filament\Resources\Courses\Tables;

use App\Models\Course;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CoursesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('title')
                    ->searchable(),
                TextColumn::make('semester')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => ucfirst((string) $state)),
                TextColumn::make('programme_type')
                    ->label('Programme')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => Course::PROGRAMME_TYPES[$state] ?? 'Not set')
                    ->color(fn (?string $state): string => match ($state) {
                        'degree' => 'info',
                        'diploma' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('credit_units')
                    ->label('Units'),
                IconColumn::make('is_elective')
                    ->label('Elective')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('semester')
                    ->options(['first' => 'First semester', 'second' => 'Second semester']),
                SelectFilter::make('programme_type')
                    ->label('Programme')
                    ->options(Course::PROGRAMME_TYPES),
            ])
            ->recordActions([
                EditAction::make(),
                // TEMPORARY: normally hidden once a course has any registrations,
                // since deleting it cascades through them (and any CBTs/results) too -
                // re-add `->hidden(fn (Course $record): bool => $record->registrations()->exists())`
                // once the one-off cleanup this was enabled for is done.
                DeleteAction::make(),
            ]);
    }
}
