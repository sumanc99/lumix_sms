<?php

namespace App\Filament\Staff\Resources\Courses\RelationManagers;

use App\Actions\Results\Engine\Scaled;
use App\Actions\Results\RescaleAssessment;
use App\Actions\Results\ResolveResultPolicy;
use App\Models\AcademicSession;
use App\Models\Assessment;
use App\Models\Course;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;

/**
 * The assessments (CA tests and exams) of a course in a session (the current
 * one unless another is chosen): the columns the marks sheets are built
 * from. The Admin or Exam Officer of the course's school creates both CA
 * tests and exams in the current session. CBT assessments appear here too
 * (created automatically when a CBT goes live) but are read-only, except
 * that any assessment's maximum can be changed with its marks converted, so
 * the course's assessments add up to the course total.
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
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('results')->orderBy('id'))
            ->filters([
                SelectFilter::make('academic_session_id')
                    ->label('Session')
                    ->options(fn (): array => AcademicSession::query()->where('school_id', $course()->school_id)->orderByDesc('starts_on')->pluck('name', 'id')->all())
                    ->default(fn (): ?int => $sessionId())
                    ->selectablePlaceholder(false),
            ])
            ->description(fn (): ?string => $this->totalsLine())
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
                Action::make('changeMaximum')
                    ->label('Change maximum')
                    ->icon('heroicon-o-scale')
                    ->color('gray')
                    ->visible(fn (Assessment $record): bool => ! $record->hasLockedResults()
                        && auth()->user()->can('recordResults', [$record->course, $record->type]))
                    ->modalDescription(fn (Assessment $record): string => 'Now out of '.number_format((float) $record->max_score, 2).'. Every mark already recorded is converted to the new maximum (e.g. 56 out of 100 becomes 39.20 out of 70), and each change is kept in the mark\'s history. Works on finalized and CBT assessments too.')
                    ->schema(fn (Assessment $record): array => [
                        TextInput::make('max_score')
                            ->label('New maximum')
                            ->numeric()
                            ->minValue(0.01)
                            ->maxValue(RescaleAssessment::MAX)
                            ->required()
                            ->default(fn (): ?string => $this->suggestedMaximum($record))
                            ->helperText(fn (): ?string => $this->suggestedMaximum($record) === null ? null : 'Suggested: what makes this course\'s assessments add up to the course total.'),
                        Textarea::make('reason')
                            ->required()
                            ->minLength(5)
                            ->placeholder('The exam counts out of 70; the CA tests make up the other 30.'),
                    ])
                    ->modalSubmitActionLabel('Change maximum')
                    ->action(function (Assessment $record, array $data, Action $action): void {
                        try {
                            $changed = app(RescaleAssessment::class)->handle($record, $data['max_score'], $data['reason'], auth()->user());
                        } catch (DomainException $exception) {
                            Notification::make()->danger()->title('Not changed')->body($exception->getMessage())->persistent()->send();
                            $action->halt();

                            return;
                        }

                        Notification::make()->success()->title('Maximum changed')->body("{$changed} mark(s) converted.")->send();
                    }),
                // results compiled from it keep it
                DeleteAction::make()
                    ->hidden(fn (Assessment $record): bool => $record->hasLockedResults()),
            ]);
    }

    /**
     * What the shown session's assessments add up to, against the course
     * total of the result policy in force for that year (when there is one).
     */
    protected function totalsLine(): ?string
    {
        $session = AcademicSession::query()->find($this->getTableFilterState('academic_session_id')['value'] ?? null);

        if ($session === null) {
            return null;
        }

        $sum = Assessment::query()->where('course_id', $this->getOwnerRecord()->id)->where('academic_session_id', $session->id)->sum('max_score');
        $total = $this->courseTotal($session);
        $line = 'These assessments add up to '.number_format((float) $sum, 2).' marks';

        return $total === null ? $line.'.' : $line.', and the course total is '.number_format($total, 2).((float) $sum === $total ? '.' : ': change a maximum so they match before compiling.');
    }

    /**
     * The course total that results for this course are compiled out of in
     * the session's year, or null when no result policy is in force.
     */
    protected function courseTotal(AcademicSession $session): ?float
    {
        $course = $this->getOwnerRecord();
        $programmeType = $course->department?->programme_type ?? $course->programme_type;
        $snapshot = blank($session->academic_year) ? null : app(ResolveResultPolicy::class)->snapshot($course->school_id, $programmeType, (string) $session->academic_year);

        return $snapshot === null ? null : (float) Scaled::format($snapshot->scale->courseTotal, Scaled::SCORE, 2);
    }

    /**
     * The maximum that makes the course's assessments in the record's session
     * add up to the course total, when that is more than 0.
     */
    protected function suggestedMaximum(Assessment $record): ?string
    {
        $total = $this->courseTotal($record->academicSession);
        $others = (float) Assessment::query()->where('course_id', $record->course_id)->where('academic_session_id', $record->academic_session_id)->whereKeyNot($record->id)->sum('max_score');

        return $total === null || $total - $others <= 0 || $total - $others === (float) $record->max_score ? null : number_format($total - $others, 2, '.', '');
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
