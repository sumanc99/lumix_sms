<?php

namespace App\Filament\Student\Resources\Courses\Tables;

use App\Models\Course;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;

class CoursesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultGroup('semester')
            ->groups([
                Group::make('semester')
                    ->getTitleFromRecordUsing(fn (Course $record): string => $record->semester ? ucfirst($record->semester).' Semester' : 'No semester set')
                    ->titlePrefixedWithLabel(false)
                    ->collapsible(false),
            ])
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
