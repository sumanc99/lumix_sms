<?php

namespace App\Filament\Resources\ResultCompilations\Tables;

use App\Models\ResultCompilation;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ResultCompilationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['academicSession', 'department', 'compiler'])->withCount('semesterResults'))
            ->defaultSort('semester_order', 'desc')
            ->emptyStateHeading('No results compiled yet')
            ->emptyStateDescription('Use "Compile results": choose a session, department and level, check what is ready, and compile.')
            ->columns([
                TextColumn::make('academicSession.name')->label('Session')->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('semester_order', $direction)),
                TextColumn::make('department.name')->label('Department')->searchable(),
                TextColumn::make('level_code')->label('Level'),
                TextColumn::make('semester_results_count')->label('Students'),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ResultCompilation::STATUSES[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        ResultCompilation::FINALIZED => 'success',
                        ResultCompilation::DISCARDED => 'gray',
                        default => 'warning',
                    }),
                IconColumn::make('is_stale')
                    ->label('Out of date')
                    ->boolean()
                    ->trueIcon('heroicon-o-exclamation-triangle')
                    ->trueColor('warning')
                    ->falseIcon('heroicon-o-check')
                    ->falseColor('gray'),
                TextColumn::make('compiled_at')->label('Compiled')->since()->description(fn (ResultCompilation $record): ?string => $record->compiler?->name),
            ])
            ->filters([
                SelectFilter::make('academic_session_id')->label('Session')->relationship('academicSession', 'name'),
                SelectFilter::make('status')->options(ResultCompilation::STATUSES),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}
