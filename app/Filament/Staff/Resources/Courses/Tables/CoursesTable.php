<?php

namespace App\Filament\Staff\Resources\Courses\Tables;

use App\Filament\Resources\Concerns\ProgrammeMismatchWarning;
use App\Filament\Staff\Resources\Courses\CourseSheetActions;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CoursesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withLevelProgrammeType())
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
                ProgrammeMismatchWarning::column("This course's level is set up for the other programme (Degree or Diploma) than the course."),
            ])
            ->filters([
                ProgrammeMismatchWarning::filter(),
            ])
            ->recordActions([
                CourseSheetActions::group(),
                ViewAction::make(),
            ]);
    }
}
