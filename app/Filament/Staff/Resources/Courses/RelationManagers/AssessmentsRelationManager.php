<?php

namespace App\Filament\Staff\Resources\Courses\RelationManagers;

use App\Models\AcademicSession;
use App\Models\Assessment;
use App\Models\Course;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;

/**
 * The assessments (CA tests and exams) of a course in the current session:
 * the columns the marks sheets are built from. The Admin or Exam Officer of
 * the course's school creates both CA tests and exams. CBT assessments
 * appear here too (created automatically when a CBT goes live) but are
 * read-only.
 */
class AssessmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'assessments';

    protected static ?string $title = 'Assessments';

    /**
     * Managers on a View page are read-only by default; this one creates and
     * edits assessments (each action is authorised by AssessmentPolicy).
     */
    public function isReadOnly(): bool
    {
        return false;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $user->can('recordResults', [$ownerRecord, Assessment::TYPE_TEST])
            || $user->can('recordResults', [$ownerRecord, Assessment::TYPE_EXAM]);
    }

    public function table(Table $table): Table
    {
        $course = fn (): Course => $this->getOwnerRecord();
        $sessionId = fn (): ?int => AcademicSession::currentFor($course()->school_id)?->id;

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->where('academic_session_id', $sessionId())->withCount('results')->orderBy('id'))
            ->emptyStateHeading('No assessments yet')
            ->emptyStateDescription('Create the CA tests (or the exam) for this course, then download the marks sheet from the Sheets menu.')
            ->columns([
                TextColumn::make('title'),
                TextColumn::make('type')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === Assessment::TYPE_TEST ? 'Test / CA' : 'Exam'),
                TextColumn::make('source')
                    ->badge()
                    ->color(fn (string $state): string => $state === Assessment::SOURCE_CBT ? 'info' : 'gray')
                    ->formatStateUsing(fn (string $state): string => $state === Assessment::SOURCE_CBT ? 'CBT (automatic)' : 'Manual'),
                TextColumn::make('max_score')
                    ->label('Out of')
                    ->numeric(decimalPlaces: 0),
                TextColumn::make('results_count')
                    ->label('Marks recorded'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => $state === Assessment::STATUS_FINALIZED ? 'success' : 'warning')
                    ->formatStateUsing(fn (string $state): string => ucfirst($state)),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('New assessment')
                    ->createAnother(false)
                    ->schema(fn (): array => $this->assessmentFields())
                    ->mutateDataUsing(function (array $data) use ($course, $sessionId): array {
                        abort_unless(auth()->user()->can('recordResults', [$course(), $data['type']]), 403);

                        return $data + [
                            'academic_session_id' => $sessionId(),
                            'created_by' => auth()->id(),
                            'status' => Assessment::STATUS_OPEN,
                        ];
                    })
                    ->visible(fn (): bool => $sessionId() !== null),
            ])
            ->recordActions([
                EditAction::make()
                    ->schema(fn (): array => $this->assessmentFields(editing: true)),
                Action::make('finalize')
                    ->label('Finalize')
                    ->icon('heroicon-o-lock-closed')
                    ->requiresConfirmation()
                    ->modalDescription('Finalizing locks the marks: they can no longer be uploaded or changed, and they become official for the Result Compiler.')
                    ->visible(fn (Assessment $record): bool => auth()->user()->can('update', $record))
                    ->action(fn (Assessment $record) => $record->update(['status' => Assessment::STATUS_FINALIZED, 'finalized_at' => now()])),
                Action::make('reopen')
                    ->label('Reopen')
                    ->icon('heroicon-o-lock-open')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->visible(fn (Assessment $record): bool => ! $record->isCbt()
                        && $record->isFinalized()
                        && ! $record->hasLockedResults()
                        && auth()->user()->can('recordResults', [$record->course, $record->type]))
                    ->action(fn (Assessment $record) => $record->update(['status' => Assessment::STATUS_OPEN, 'finalized_at' => null])),
                // results compiled from it keep it
                DeleteAction::make()
                    ->hidden(fn (Assessment $record): bool => $record->hasLockedResults()),
            ]);
    }

    /**
     * @return array<int, mixed>
     */
    protected function assessmentFields(bool $editing = false): array
    {
        $course = $this->getOwnerRecord();
        $user = auth()->user();

        $types = array_filter([
            Assessment::TYPE_TEST => $user->can('recordResults', [$course, Assessment::TYPE_TEST]) ? 'Test / CA' : null,
            Assessment::TYPE_EXAM => $user->can('recordResults', [$course, Assessment::TYPE_EXAM]) ? 'Exam' : null,
        ]);

        return [
            TextInput::make('title')
                ->required()
                ->maxLength(255)
                ->placeholder('CA 1')
                ->unique(
                    ignoreRecord: true,
                    modifyRuleUsing: fn (Unique $rule) => $rule
                        ->where('course_id', $course->id)
                        ->where('academic_session_id', AcademicSession::currentFor($course->school_id)?->id),
                ),
            Select::make('type')
                ->options($types)
                ->required()
                ->disabled($editing),
            TextInput::make('max_score')
                ->label('Maximum score')
                ->numeric()
                ->minValue(fn (?Assessment $record) => max(1, (float) ($record?->results()->max('score') ?? 0)))
                ->maxValue(1000)
                ->required()
                ->helperText('The most a student can score. It cannot go below a mark already recorded.'),
        ];
    }
}
