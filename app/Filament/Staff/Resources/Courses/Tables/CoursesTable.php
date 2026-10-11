<?php

namespace App\Filament\Staff\Resources\Courses\Tables;

use App\Filament\Staff\Resources\Courses\CourseSheetActions;
use Filament\Actions\ViewAction;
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
                TextColumn::make('semester')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => ucfirst((string) $state)),
                TextColumn::make('credit_units')
                    ->label('Units')
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                CourseSheetActions::group(),
                ViewAction::make(),
            ]);
    }
}
