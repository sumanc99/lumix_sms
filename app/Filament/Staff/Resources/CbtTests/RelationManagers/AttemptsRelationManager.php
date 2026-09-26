<?php

namespace App\Filament\Staff\Resources\CbtTests\RelationManagers;

use App\Actions\Cbt\ManageAttemptSession;
use App\Models\CbtAttempt;
use App\Models\CbtAttemptEvent;
use App\Models\CbtTest;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * How each student's attempt went: when it started and ended, how, how often
 * they left the page, and the log of what happened. Read-only, apart from the
 * Exam Officer clearing a stuck session lock (a student locked out of their
 * own attempt after using up the takeovers).
 */
class AttemptsRelationManager extends RelationManager
{
    protected static string $relationship = 'attempts';

    protected static ?string $title = 'Attempts';

    /**
     * Managers on a View page are read-only by default; the reset action is authorised by its own visibility rule.
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord->status !== CbtTest::DRAFT;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('student')->withCount('events')->orderByDesc('id'))
            ->emptyStateHeading('No attempts yet')
            ->columns([
                TextColumn::make('student.name')->label('Student')->searchable(),
                TextColumn::make('student.matric_number')->label('Matric number')->searchable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'in_progress' => 'info',
                        'submitted' => 'success',
                        default => 'warning',
                    })
                    ->formatStateUsing(fn (string $state): string => str($state)->replace('_', ' ')->ucfirst()->toString()),
                TextColumn::make('finalized_reason')
                    ->label('Ended by')
                    ->placeholder('—')
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'student' => 'Student',
                        'time_expired' => 'Time ran out',
                        'violation_limit' => 'Left the page too often',
                        'cbt_closed' => 'CBT closed',
                        default => (string) $state,
                    }),
                TextColumn::make('started_at')->dateTime('j M Y, H:i'),
                TextColumn::make('submitted_at')->dateTime('j M Y, H:i')->placeholder('—'),
                TextColumn::make('violation_count')
                    ->label('Left page')
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'danger' : 'gray'),
                TextColumn::make('claim_count')->label('Takeovers')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('score')->numeric(decimalPlaces: 2)->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                Action::make('log')
                    ->label('Activity')
                    ->icon('heroicon-o-clipboard-document-list')
                    ->color('gray')
                    ->modalHeading(fn (CbtAttempt $record): string => "Activity: {$record->student->name}")
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->modalContent(fn (CbtAttempt $record) => view('filament.cbt-attempt-activity', [
                        'events' => $record->events()->reorder()->orderBy('id')->get()
                            ->map(fn (CbtAttemptEvent $event): array => [
                                'time' => ($event->occurred_at ?? $event->received_at ?? $event->created_at)?->format('j M Y, H:i:s') ?? '—',
                                'label' => $event->label(),
                                'counted' => $event->counted,
                            ])->all(),
                    ])),
                Action::make('resetSession')
                    ->label('Reset session lock')
                    ->icon('heroicon-o-lock-open')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalDescription('Use this when the student is locked out of their own attempt (for example after a browser crash). The next window they open will continue it, and their takeover count starts again. Their answers and time are not affected.')
                    ->visible(fn (CbtAttempt $record): bool => $record->isInProgress()
                        && (auth()->user()->isAdmin() || auth()->user()->isExamOfficer())
                        && $record->cbtTest->course->school_id === auth()->user()->school_id)
                    ->action(function (CbtAttempt $record): void {
                        app(ManageAttemptSession::class)->reset($record);

                        Notification::make()->title('Session lock cleared')->success()->send();
                    }),
            ]);
    }
}
