<?php

namespace App\Filament\Resources\Concerns;

use App\Filament\Staff\Resources\CbtTests\CbtTestActions;
use App\Filament\Staff\Resources\CbtTests\CbtTestResource;
use App\Models\CbtTest;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Standalone "every closed CBT of my school, in one flat list" page, shared
 * by the Admin and Staff panels - the closed-CBT counterpart to
 * HasLiveCbtManagement, so reopening one, retrying a stuck cleanup, or
 * downloading its scores never needs a trip through CBT Tests' own
 * Department -> Level -> Course drill-down either. Deeper review (attempts,
 * granting a retake before closing again) still happens on ViewCbtTest,
 * which "View" here drops straight into, same as the live-CBT page.
 */
trait HasClosedCbtManagement
{
    protected static ?string $title = 'Manage Closed CBTs';

    protected static ?string $navigationLabel = 'Manage Closed CBTs';

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('viewAny', CbtTest::class) ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                CbtTest::query()
                    ->where('status', CbtTest::CLOSED)
                    ->whereHas('course', fn (Builder $query) => $query->where('school_id', auth()->user()->school_id))
                    ->with(['course.department', 'academicSession'])
            )
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')->searchable(),
                TextColumn::make('course.code')->label('Course')->searchable(),
                TextColumn::make('course.department.name')->label('Department')->placeholder('Shared elective'),
                TextColumn::make('type')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === CbtTest::TYPE_EXAM ? 'Exam' : 'Test / CA'),
                TextColumn::make('academicSession.name')->label('Session'),
            ])
            ->recordActions([
                ViewAction::make()->url(fn (CbtTest $record): string => CbtTestResource::getUrl('view', ['record' => $record])),
                CbtTestActions::reopen(),
                CbtTestActions::retryCleanup(),
                CbtTestActions::scoreDownloads(),
            ])
            ->emptyStateHeading('No closed CBTs yet')
            ->emptyStateDescription('CBTs appear here once they have been closed.');
    }
}
