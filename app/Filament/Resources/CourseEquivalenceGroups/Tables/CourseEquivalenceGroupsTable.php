<?php

namespace App\Filament\Resources\CourseEquivalenceGroups\Tables;

use App\Models\Department;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CourseEquivalenceGroupsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('courses'))
            ->defaultSort('name')
            ->emptyStateHeading('No course equivalences yet')
            ->emptyStateDescription('Group courses that should count as the same course, e.g. each department\'s own GST101, so taking one after another counts as a repeat.')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold'),
                TextColumn::make('programme_type')
                    ->label('Programme')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Department::PROGRAMME_TYPES[$state] ?? $state)
                    ->color(fn (string $state): string => $state === 'degree' ? 'info' : 'warning'),
                TextColumn::make('courses.code')
                    ->label('Courses')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('updated_at')
                    ->label('Last changed')
                    ->since()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('programme_type')
                    ->label('Programme')
                    ->options(Department::PROGRAMME_TYPES),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
