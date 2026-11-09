<?php

namespace App\Filament\Resources\ScoreAdjustments\Tables;

use App\Filament\Resources\ScoreAdjustments\ScoreAdjustmentResource;
use App\Models\ScoreAdjustmentBatch;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ScoreAdjustmentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['course', 'academicSession', 'requester', 'decider'])->withCount('items'))
            ->defaultSort('requested_at', 'desc')
            ->emptyStateHeading('No score adjustments')
            ->emptyStateDescription('Use "Request correction" to change one student\'s mark, or "Request moderation" to add marks to (or take them from) a course\'s totals.')
            ->columns([
                TextColumn::make('requested_at')->label('Asked for')->since()->sortable()->description(fn (ScoreAdjustmentBatch $record): ?string => $record->requester?->name),
                TextColumn::make('kind')->badge()->color('gray')->formatStateUsing(fn (string $state): string => ScoreAdjustmentBatch::KINDS[$state] ?? $state),
                TextColumn::make('course.code')->label('Course')->searchable()->description(fn (ScoreAdjustmentBatch $record): string => $record->academicSession->name),
                TextColumn::make('items_count')->label('Students'),
                TextColumn::make('reason')->limit(60)->tooltip(fn (ScoreAdjustmentBatch $record): string => $record->reason)->wrap(),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ScoreAdjustmentBatch::STATUSES[$state] ?? $state)
                    ->color(fn (string $state): string => ScoreAdjustmentResource::statusColor($state)),
                TextColumn::make('fail_to_pass')
                    ->label('Fail → pass')
                    ->badge()
                    ->state(fn (ScoreAdjustmentBatch $record): ?string => match (true) {
                        $record->self_approved => 'Self-approved',
                        $record->isPending() && $record->crosses_pass_threshold && $record->requested_by === auth()->id() => 'Needs a second person',
                        $record->crosses_pass_threshold => 'Fail → pass',
                        default => null,
                    })
                    ->color(fn (string $state): string => $state === 'Needs a second person' ? 'danger' : 'warning')
                    ->placeholder('—'),
                TextColumn::make('decided_at')->label('Decided')->since()->placeholder('—')->description(fn (ScoreAdjustmentBatch $record): ?string => $record->decider?->name),
            ])
            ->filters([
                SelectFilter::make('kind')->options(ScoreAdjustmentBatch::KINDS),
                SelectFilter::make('status')->options(ScoreAdjustmentBatch::STATUSES),
                SelectFilter::make('academic_session_id')->label('Session')->relationship('academicSession', 'name'),
                Filter::make('self_approved')
                    ->label('Self-approved fail → pass')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->where('self_approved', true)),
            ])
            ->recordActions([
                ViewAction::make()->label('Open'),
            ]);
    }
}
