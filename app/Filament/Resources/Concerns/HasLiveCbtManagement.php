<?php

namespace App\Filament\Resources\Concerns;

use App\Filament\Staff\Resources\CbtTests\CbtTestActions;
use App\Filament\Staff\Resources\CbtTests\CbtTestResource;
use App\Models\CbtTest;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Standalone "every live CBT of my school, in one flat list" page, shared by
 * the Admin and Staff panels - a direct sidebar item so the Admin or Exam
 * Officer doesn't have to drill through CBT Tests' own Department -> Level
 * -> Course steps first to find whichever one is actually live right now.
 * Everything beyond what's useful on a live CBT (viewing attempts, granting
 * a retake, downloading the closure report, reopening) still happens on the
 * normal ViewCbtTest page, which "View" here drops straight into.
 */
trait HasLiveCbtManagement
{
    protected static ?string $title = 'Manage Live CBTs';

    protected static ?string $navigationLabel = 'Manage Live CBTs';

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('viewAny', CbtTest::class) ?? false;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')
                ->label('New CBT')
                ->icon('heroicon-o-plus')
                ->url(fn (): string => CbtTestResource::getUrl('create'))
                ->visible(fn (): bool => auth()->user()->can('create', CbtTest::class)),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                CbtTest::query()
                    ->where('status', CbtTest::LIVE)
                    ->whereHas('course', fn (Builder $query) => $query->where('school_id', auth()->user()->school_id))
                    ->with(['course.department', 'academicSession'])
                    ->withCount([
                        'questions',
                        'attempts',
                        'attempts as in_progress_attempts_count' => fn (Builder $query) => $query->where('status', 'in_progress'),
                        'attempts as submitted_attempts_count' => fn (Builder $query) => $query->whereIn('status', ['submitted', 'auto_submitted']),
                    ])
            )
            ->defaultSort('ends_at')
            ->columns([
                TextColumn::make('title')->searchable(),
                TextColumn::make('course.code')->label('Course')->searchable(),
                TextColumn::make('course.department.name')->label('Department')->placeholder('Shared elective'),
                TextColumn::make('type')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === CbtTest::TYPE_EXAM ? 'Exam' : 'Test / CA'),
                TextColumn::make('academicSession.name')->label('Session'),
                TextColumn::make('starts_at')->label('Opens')->dateTime()->placeholder('Any time'),
                TextColumn::make('ends_at')->label('Closes')->dateTime()->placeholder('No closing time set'),
                TextColumn::make('questions_count')->label('Questions'),
                TextColumn::make('in_progress_attempts_count')->label('In progress'),
                TextColumn::make('submitted_attempts_count')->label('Submitted'),
            ])
            ->recordActions([
                ViewAction::make()->url(fn (CbtTest $record): string => CbtTestResource::getUrl('view', ['record' => $record])),
                Action::make('viewStudents')
                    ->label('View students')
                    ->icon('heroicon-o-users')
                    ->color('gray')
                    ->url(fn (CbtTest $record): string => CbtTestResource::getUrl('attempts', ['record' => $record])),
                CbtTestActions::generateAccessCodes(),
                CbtTestActions::close(),
                CbtTestActions::reschedule(),
            ])
            ->emptyStateHeading('No live CBTs right now')
            ->emptyStateDescription('CBTs appear here once they are published, and while they are still open to students.');
    }
}
