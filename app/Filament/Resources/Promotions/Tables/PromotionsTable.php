<?php

namespace App\Filament\Resources\Promotions\Tables;

use App\Actions\Results\ManagePromotionDecisions;
use App\Filament\Resources\Promotions\PromotionResource;
use App\Models\PromotionDecision;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class PromotionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->current()->with(['student', 'department', 'decider', 'supersedes']))
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('academic_year')->orderBy('level_code')->orderBy('student_id'))
            ->emptyStateHeading('No promotions here')
            ->emptyStateDescription('Promotions are worked out when the last semester of a year is finalized for a department and level, or with "Work out promotions".')
            ->columns([
                TextColumn::make('student.name')->label('Student')->description(fn (PromotionDecision $record): string => $record->student->matric_number)->searchable(['name', 'matric_number']),
                TextColumn::make('academic_year')->label('Year'),
                TextColumn::make('department.name')->label('Department')->description(fn (PromotionDecision $record): string => $record->level_code.($record->is_final_level ? ' (final)' : '')),
                TextColumn::make('facts.cgpa')->label('CGPA')->placeholder('—')->alignEnd(),
                TextColumn::make('outstanding')
                    ->label('Outstanding')
                    ->state(fn (PromotionDecision $record): int => count($record->facts['outstanding']))
                    ->color(fn (int $state): string => $state > 0 ? 'danger' : 'gray')
                    ->alignEnd(),
                TextColumn::make('recommended_outcome')
                    ->label('Recommended')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => PromotionResource::outcomeLabel($state))
                    ->color(fn (string $state): string => PromotionResource::outcomeColor($state))
                    ->description(fn (PromotionDecision $record): string => PromotionResource::movementLabel($record->recommended_movement)),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state, PromotionDecision $record): string => (PromotionDecision::STATUSES[$state] ?? $state).($record->isOverridden() ? ': '.PromotionResource::outcomeLabel($record->final_outcome) : ''))
                    ->color(fn (string $state): string => PromotionResource::statusColor($state))
                    ->description(fn (PromotionDecision $record): ?string => $record->decider?->name),
                TextColumn::make('flags')
                    ->label('To look at')
                    ->badge()
                    ->state(fn (PromotionDecision $record): array => array_values(array_filter([
                        $record->warnings !== [] ? count($record->warnings).' warning(s)' : null,
                        $record->isOverridden() ? 'Overridden' : null,
                        $record->replacesAnAppliedDecision() ? 'Already applied before' : null,
                    ])))
                    ->color('warning')
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('academic_year')
                    ->label('Year')
                    ->options(fn (): array => PromotionDecision::query()->where('school_id', auth()->user()->school_id)->distinct()->orderByDesc('academic_year')->pluck('academic_year', 'academic_year')->all()),
                SelectFilter::make('department_id')->label('Department')->relationship('department', 'name'),
                SelectFilter::make('level_code')
                    ->label('Level')
                    ->options(fn (): array => PromotionDecision::query()->where('school_id', auth()->user()->school_id)->distinct()->orderBy('level_code')->pluck('level_code', 'level_code')->all()),
            ])
            ->recordActions([
                ViewAction::make()->label('Open'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve')
                        ->label('Approve as recommended')
                        ->icon(Heroicon::OutlinedCheck)
                        ->requiresConfirmation()
                        ->modalDescription('Approves each chosen recommendation as it is. Any that can\'t be approved (already applied, superseded, or a semester of the year reopened) are left and listed.')
                        ->deselectRecordsAfterCompletion()
                        ->action(fn (Collection $records) => self::report(app(ManagePromotionDecisions::class)->approveMany($records, auth()->user()), 'approved')),
                    BulkAction::make('apply')
                        ->label('Apply')
                        ->icon(Heroicon::OutlinedForward)
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalDescription('Moves each chosen student as decided: up a level, kept on the level, graduated or withdrawn, recorded in their level history. Only approved decisions are applied, once the current session is in the next academic year. Applying can\'t be undone.')
                        ->deselectRecordsAfterCompletion()
                        ->action(fn (Collection $records) => self::report(app(ManagePromotionDecisions::class)->applyMany($records, auth()->user()), 'applied')),
                ])->visible(fn (): bool => auth()->user()->can('create', PromotionDecision::class)),
            ]);
    }

    /**
     * @param  array{done: int, skipped: array<int, string>}  $result
     */
    protected static function report(array $result, string $done): void
    {
        $notification = Notification::make()->title("{$result['done']} {$done}");

        if ($result['skipped'] === []) {
            $notification->success()->send();

            return;
        }

        $more = count($result['skipped']) > 10 ? ' And '.(count($result['skipped']) - 10).' more.' : '';
        $notification->warning()->body(count($result['skipped']).' not '.$done.': '.implode(' ', array_slice($result['skipped'], 0, 10)).$more)->persistent()->send();
    }
}
