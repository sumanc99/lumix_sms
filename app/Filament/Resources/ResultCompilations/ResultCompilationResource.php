<?php

namespace App\Filament\Resources\ResultCompilations;

use App\Actions\Results\CheckCompileReadiness;
use App\Filament\Resources\ResultCompilations\Pages\ListResultCompilations;
use App\Filament\Resources\ResultCompilations\Pages\ViewResultCompilation;
use App\Filament\Resources\ResultCompilations\RelationManagers\SemesterResultsRelationManager;
use App\Filament\Resources\ResultCompilations\Tables\ResultCompilationsTable;
use App\Filament\Resources\ScoreAdjustments\ScoreAdjustmentResource;
use App\Models\AcademicSession;
use App\Models\CourseResult;
use App\Models\CumulativeRestatement;
use App\Models\Department;
use App\Models\Level;
use App\Models\ResultCompilation;
use App\Models\ResultCompilationEvent;
use App\Models\ScoreAdjustmentBatch;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\UnorderedList;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ResultCompilationResource extends Resource
{
    protected static ?string $model = ResultCompilation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Results';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Results';

    protected static ?string $modelLabel = 'result batch';

    /** @var array<string, array{ready: bool, blocks: array<int, string>, warnings: array<int, string>}> */
    private static array $readiness = [];

    public static function table(Table $table): Table
    {
        return ResultCompilationsTable::configure($table);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Callout::make('Out of date')
                    ->description('Something these results depend on has changed since they were compiled. Compile them again.')
                    ->warning()
                    ->visible(fn (ResultCompilation $record): bool => $record->is_stale),
                Section::make('Batch')
                    ->icon(Heroicon::OutlinedDocumentChartBar)
                    ->columns(['default' => 2, 'md' => 4])
                    ->schema([
                        TextEntry::make('academicSession.name')->label('Session'),
                        TextEntry::make('department.name')->label('Department'),
                        TextEntry::make('level_code')->label('Level'),
                        TextEntry::make('status')
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => ResultCompilation::STATUSES[$state] ?? $state)
                            ->color(fn (string $state): string => match ($state) {
                                ResultCompilation::FINALIZED => 'success',
                                ResultCompilation::DISCARDED => 'gray',
                                default => 'warning',
                            }),
                        TextEntry::make('policyVersion')
                            ->label('Rules used')
                            ->state(fn (ResultCompilation $record): string => $record->policyVersion->policy->scopeLabel()." policy v{$record->policyVersion->version_number}, in force from {$record->policyVersion->effective_from_academic_year}"),
                        TextEntry::make('policyVersion.gradingScheme.name')->label('Grading scheme'),
                        TextEntry::make('compiled_at')->label('Compiled')->dateTime('j M Y, H:i')->helperText(fn (ResultCompilation $record): ?string => $record->compiler?->name),
                        TextEntry::make('semester_results_count')->label('Students')->state(fn (ResultCompilation $record): int => $record->semesterResults()->count()),
                    ]),
                Section::make('Later semesters restated')
                    ->icon(Heroicon::OutlinedArrowPathRoundedSquare)
                    ->description('Compiling these results again changed the cumulative figures of these students\' later semesters. Their own GPAs did not change.')
                    ->visible(fn (ResultCompilation $record): bool => CumulativeRestatement::query()->where('result_compilation_id', $record->id)->exists())
                    ->schema([
                        RepeatableEntry::make('restatements')
                            ->hiddenLabel()
                            ->state(fn (ResultCompilation $record): array => CumulativeRestatement::query()
                                ->where('result_compilation_id', $record->id)
                                ->with('semesterResult.student', 'semesterResult.academicSession')
                                ->latest('restated_at')
                                ->get()
                                ->map(fn (CumulativeRestatement $restatement): array => [
                                    'student' => "{$restatement->semesterResult->student->name} ({$restatement->semesterResult->student->matric_number})",
                                    'semester' => $restatement->semesterResult->academicSession->name,
                                    'cgpa' => self::point($restatement->old_cgpa).' → '.self::point($restatement->new_cgpa),
                                    'units' => "{$restatement->old_ctcr} → {$restatement->new_ctcr}",
                                    'when' => $restatement->restated_at->format('j M Y, H:i').' by '.$restatement->by,
                                ])->all())
                            ->table([TableColumn::make('Student'), TableColumn::make('Semester'), TableColumn::make('CGPA'), TableColumn::make('CTCR'), TableColumn::make('When')])
                            ->schema([TextEntry::make('student'), TextEntry::make('semester'), TextEntry::make('cgpa')->weight('semibold'), TextEntry::make('units'), TextEntry::make('when')->color('gray')]),
                    ]),
                Section::make('Score adjustments approved')
                    ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                    ->description('Corrections and moderations approved for these students\' courses in this session. Approving one makes compiled results out of date until they are compiled again.')
                    ->visible(fn (ResultCompilation $record): bool => self::approvedAdjustments($record)->exists())
                    ->collapsible()
                    ->schema([
                        RepeatableEntry::make('approvedAdjustments')
                            ->hiddenLabel()
                            ->state(fn (ResultCompilation $record): array => self::approvedAdjustments($record)
                                ->with(['course', 'decider'])
                                ->withCount(['items' => fn (Builder $query): Builder => $query->whereIn('course_registration_id', self::registrationIds($record))])
                                ->latest('decided_at')
                                ->get()
                                ->all())
                            ->table([TableColumn::make('Approved'), TableColumn::make('Kind'), TableColumn::make('Course'), TableColumn::make('Students'), TableColumn::make('Reason'), TableColumn::make('By')])
                            ->schema([
                                TextEntry::make('decided_at')->dateTime('j M Y, H:i'),
                                TextEntry::make('kind')
                                    ->badge()
                                    ->color('gray')
                                    ->formatStateUsing(fn (string $state, ScoreAdjustmentBatch $record): string => ScoreAdjustmentBatch::KINDS[$state].($record->self_approved ? ' (self-approved)' : '')),
                                TextEntry::make('course.code')
                                    ->weight('semibold')
                                    ->color('primary')
                                    ->url(fn (ScoreAdjustmentBatch $record): string => ScoreAdjustmentResource::getUrl('view', ['record' => $record])),
                                TextEntry::make('items_count'),
                                TextEntry::make('reason'),
                                TextEntry::make('decider.name'),
                            ]),
                    ]),
                Section::make('History')
                    ->icon(Heroicon::OutlinedClock)
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        RepeatableEntry::make('events')
                            ->hiddenLabel()
                            ->table([TableColumn::make('When'), TableColumn::make('Step'), TableColumn::make('By'), TableColumn::make('Students'), TableColumn::make('Warnings at the time')])
                            ->schema([
                                TextEntry::make('happened_at')->dateTime('j M Y, H:i'),
                                TextEntry::make('event')->badge()->formatStateUsing(fn (string $state): string => ResultCompilationEvent::EVENTS[$state] ?? $state),
                                TextEntry::make('by'),
                                TextEntry::make('data.students')->placeholder('—'),
                                TextEntry::make('data.warnings')->listWithLineBreaks()->bulleted()->placeholder('None'),
                            ]),
                    ]),
            ]);
    }

    /**
     * Approved adjustments of any course registration in the batch.
     *
     * @return Builder<ScoreAdjustmentBatch>
     */
    protected static function approvedAdjustments(ResultCompilation $batch): Builder
    {
        return ScoreAdjustmentBatch::query()
            ->where('status', ScoreAdjustmentBatch::APPROVED)
            ->whereHas('items', fn (Builder $query): Builder => $query->whereIn('course_registration_id', self::registrationIds($batch)));
    }

    /**
     * @return Builder<CourseResult>
     */
    protected static function registrationIds(ResultCompilation $batch): Builder
    {
        return CourseResult::query()
            ->whereIn('semester_result_id', $batch->semesterResults()->select('id'))
            ->select('course_registration_id');
    }

    public static function point(mixed $value): string
    {
        return $value === null ? '—' : number_format((float) $value, 2);
    }

    /**
     * Session, department and level, with what stops compiling (or only
     * warns) shown live as they are chosen.
     *
     * @return array<int, mixed>
     */
    public static function compileFields(): array
    {
        $schoolId = auth()->user()->school_id;

        return [
            Select::make('academic_session_id')
                ->label('Session')
                ->options(fn (): array => AcademicSession::query()->where('school_id', $schoolId)->orderByDesc('starts_on')->pluck('name', 'id')->all())
                ->default(fn (): ?int => AcademicSession::currentFor($schoolId)?->id)
                ->required()
                ->live(),
            Select::make('department_id')
                ->label('Department')
                ->options(fn (): array => Department::query()->where('school_id', $schoolId)->orderBy('name')->get()->mapWithKeys(fn (Department $department): array => [$department->id => $department->labelWithProgramme()])->all())
                ->searchable()
                ->required()
                ->live(),
            Select::make('level_code')
                ->label('Level')
                ->options(fn (Get $get): array => Level::query()->where('school_id', $schoolId)
                    ->where('programme_type', Department::query()->whereKey($get('department_id'))->value('programme_type'))
                    ->orderBy('sort_order')->pluck('name', 'code')->all())
                ->required()
                ->live(),
            Callout::make('Ready to compile')
                ->description(fn (Get $get): string => self::readinessSummary($get)['ready'] ? 'Nothing stops these results from being compiled.' : '')
                ->success()
                ->visible(fn (Get $get): bool => self::readinessSummary($get)['ready']),
            Text::make('What stops it')->weight('semibold')->color('danger')->visible(fn (Get $get): bool => self::readinessSummary($get)['blocks'] !== []),
            UnorderedList::make(fn (Get $get): array => array_map(fn (string $line): Text => Text::make($line)->color('danger'), self::readinessSummary($get)['blocks']))->size('sm'),
            Text::make('Warnings (they don\'t stop it)')->weight('semibold')->color('warning')->visible(fn (Get $get): bool => self::readinessSummary($get)['warnings'] !== []),
            UnorderedList::make(fn (Get $get): array => array_map(fn (string $line): Text => Text::make($line)->color('warning'), self::readinessSummary($get)['warnings']))->size('sm'),
        ];
    }

    /**
     * @return array{ready: bool, blocks: array<int, string>, warnings: array<int, string>}
     */
    protected static function readinessSummary(Get $get): array
    {
        $schoolId = auth()->user()->school_id;
        $session = AcademicSession::query()->where('school_id', $schoolId)->find($get('academic_session_id'));
        $department = Department::query()->where('school_id', $schoolId)->find($get('department_id'));

        if ($session === null || $department === null || blank($get('level_code'))) {
            return ['ready' => false, 'blocks' => [], 'warnings' => []];
        }

        // the form asks for this several times per render: work it out once per request and choice
        $key = spl_object_id(request()).'|'.$session->id.'|'.$department->id.'|'.$get('level_code');

        return self::$readiness[$key] ??= (function () use ($session, $department, $get): array {
            $ready = app(CheckCompileReadiness::class)->handle($session, $department, (string) $get('level_code'));

            return ['ready' => $ready['blocks'] === [], 'blocks' => $ready['blocks'], 'warnings' => $ready['warnings']];
        })();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('school_id', auth()->user()->school_id);
    }

    public static function getRelations(): array
    {
        return [
            SemesterResultsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListResultCompilations::route('/'),
            'view' => ViewResultCompilation::route('/{record}'),
        ];
    }
}
