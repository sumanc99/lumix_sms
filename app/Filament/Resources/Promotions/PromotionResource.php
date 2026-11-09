<?php

namespace App\Filament\Resources\Promotions;

use App\Actions\Results\EvaluatePromotions;
use App\Actions\Results\GeneratePromotionReports;
use App\Filament\Resources\Promotions\Pages\ListPromotions;
use App\Filament\Resources\Promotions\Pages\ViewPromotion;
use App\Filament\Resources\Promotions\Tables\PromotionsTable;
use App\Models\AcademicSession;
use App\Models\Department;
use App\Models\PromotionDecision;
use App\Models\PromotionRule;
use App\Models\PromotionRuleCriterion;
use BackedEnum;
use Filament\Forms\Components\Radio;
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
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Each student's promotion for a year: what the rules recommend and why, the
 * decision, and applying it. EvaluatePromotions and ManagePromotionDecisions
 * check everything; these screens show what they work out.
 */
class PromotionResource extends Resource
{
    protected static ?string $model = PromotionDecision::class;

    protected static ?string $slug = 'promotions';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowTrendingUp;

    protected static string|UnitEnum|null $navigationGroup = 'Results';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Promotions';

    protected static ?string $modelLabel = 'promotion';

    public static function table(Table $table): Table
    {
        return PromotionsTable::configure($table);
    }

    public static function outcomeLabel(?string $outcome): string
    {
        return PromotionRule::OUTCOMES[$outcome] ?? (string) $outcome;
    }

    public static function movementLabel(?string $movement): string
    {
        return PromotionDecision::MOVEMENTS[$movement] ?? (string) $movement;
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            PromotionDecision::APPROVED => 'info',
            PromotionDecision::APPLIED => 'success',
            PromotionDecision::REJECTED => 'danger',
            PromotionDecision::SUPERSEDED => 'gray',
            default => 'warning',
        };
    }

    public static function outcomeColor(string $outcome): string
    {
        return match ($outcome) {
            'promote' => 'success',
            'withdraw' => 'danger',
            default => 'warning',
        };
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Callout::make('Superseded')
                    ->description('The results this was worked out from changed, so a newer decision replaced it. It is kept as history.')
                    ->color('gray')
                    ->visible(fn (PromotionDecision $record): bool => ! $record->is_current),
                Callout::make('Already applied for this year')
                    ->description('A decision this one replaced had already been applied, and applied promotions are never undone. This one can be approved or rejected to record it, but not applied: change the student\'s level or status by hand if needed.')
                    ->warning()
                    ->visible(fn (PromotionDecision $record): bool => $record->is_current && $record->replacesAnAppliedDecision()),
                Callout::make('Warnings')
                    ->description(fn (PromotionDecision $record): string => 'They don\'t stop the decision. '.implode(' ', $record->warnings))
                    ->warning()
                    ->visible(fn (PromotionDecision $record): bool => $record->warnings !== []),
                Section::make('Decision')
                    ->icon(Heroicon::OutlinedArrowTrendingUp)
                    ->columns(['default' => 2, 'md' => 4])
                    ->schema([
                        TextEntry::make('student.name')->label('Student')->helperText(fn (PromotionDecision $record): string => $record->student->matric_number),
                        TextEntry::make('academic_year')->label('Year'),
                        TextEntry::make('department.name')->label('Department')->helperText(fn (PromotionDecision $record): string => $record->level_code.($record->is_final_level ? ' (final level)' : '')),
                        TextEntry::make('status')->badge()->state(fn (PromotionDecision $record): string => $record->displayStatus())->formatStateUsing(fn (string $state): string => PromotionDecision::STATUSES[$state] ?? $state)->color(fn (string $state): string => self::statusColor($state)),
                        TextEntry::make('recommended_outcome')
                            ->label('Recommended')
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => self::outcomeLabel($state))
                            ->color(fn (string $state): string => self::outcomeColor($state))
                            ->helperText(fn (PromotionDecision $record): string => self::movementLabel($record->recommended_movement)."; rule {$record->rule_number}"),
                        TextEntry::make('final_outcome')
                            ->label('Decided instead')
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => self::outcomeLabel($state))
                            ->color(fn (string $state): string => self::outcomeColor($state))
                            ->helperText(fn (PromotionDecision $record): string => self::movementLabel($record->final_movement))
                            ->visible(fn (PromotionDecision $record): bool => $record->isOverridden()),
                        TextEntry::make('override_reason')->label('Why')->visible(fn (PromotionDecision $record): bool => $record->isOverridden()),
                        TextEntry::make('decided_at')->label('Decided')->dateTime('j M Y, H:i')->placeholder('—')->helperText(fn (PromotionDecision $record): ?string => $record->decider?->name),
                        TextEntry::make('decision_note')->label('Note')->placeholder('—'),
                        TextEntry::make('applied_at')->label('Applied')->dateTime('j M Y, H:i')->placeholder('—')->helperText(fn (PromotionDecision $record): ?string => $record->applier?->name),
                    ]),
                Section::make('What it was worked out from')
                    ->icon(Heroicon::OutlinedCalculator)
                    ->columns(['default' => 2, 'md' => 4])
                    ->schema([
                        TextEntry::make('facts.cgpa')->label('CGPA at the end of the year')->placeholder('none'),
                        TextEntry::make('units')->label('Units passed this year')->state(fn (PromotionDecision $record): string => "{$record->facts['year_earned_units']} of {$record->facts['year_registered_units']}"),
                        TextEntry::make('facts.previous_outcome')->label('Last year\'s outcome')->formatStateUsing(fn (?string $state): string => self::outcomeLabel($state))->placeholder('none recorded'),
                        TextEntry::make('policyVersion.version_number')->label('Rules used')->formatStateUsing(fn (PromotionDecision $record): string => $record->policyVersion->policy->scopeLabel()." policy v{$record->policyVersion->version_number}"),
                        TextEntry::make('outstanding')
                            ->label('Outstanding courses')
                            ->columnSpan(['default' => 2, 'md' => 4])
                            ->state(fn (PromotionDecision $record): array => array_map(
                                fn (array $course): string => "{$course['code']} ({$course['units']} units".($course['from_opening_balance'] ? ', from before Lumix' : '').')',
                                $record->facts['outstanding'],
                            ))
                            ->badge()
                            ->color('danger')
                            ->placeholder('None'),
                    ]),
                Section::make('Rules tried, in order')
                    ->icon(Heroicon::OutlinedListBullet)
                    ->description('The first rule whose conditions all hold decides.')
                    ->collapsible()
                    ->schema([
                        RepeatableEntry::make('rulesTried')
                            ->hiddenLabel()
                            ->state(fn (PromotionDecision $record): array => self::ruleRows($record))
                            ->table([TableColumn::make('Rule'), TableColumn::make('Outcome'), TableColumn::make('Conditions'), TableColumn::make('Result')])
                            ->schema([
                                TextEntry::make('rule'),
                                TextEntry::make('outcome')->weight('semibold'),
                                TextEntry::make('conditions')->listWithLineBreaks()->bulleted(),
                                TextEntry::make('result')->badge()->color(fn (string $state): string => $state === 'Decides' ? 'success' : 'gray'),
                            ]),
                    ]),
                Section::make('Earlier decisions')
                    ->icon(Heroicon::OutlinedClock)
                    ->description('Replaced when the results they were worked out from changed.')
                    ->collapsible()
                    ->collapsed()
                    ->visible(fn (PromotionDecision $record): bool => $record->supersedes_id !== null)
                    ->schema([
                        RepeatableEntry::make('earlierDecisions')
                            ->hiddenLabel()
                            ->state(fn (PromotionDecision $record): array => self::earlierRows($record))
                            ->table([TableColumn::make('Worked out'), TableColumn::make('Recommended'), TableColumn::make('Decided'), TableColumn::make('Applied'), TableColumn::make('Replaced')])
                            ->schema([
                                TextEntry::make('evaluated'),
                                TextEntry::make('recommended'),
                                TextEntry::make('decided')->placeholder('—'),
                                TextEntry::make('applied')->placeholder('—'),
                                TextEntry::make('replaced'),
                            ]),
                    ]),
            ]);
    }

    /**
     * @return array<int, array{rule: string, outcome: string, conditions: array<int, string>, result: string}>
     */
    protected static function ruleRows(PromotionDecision $decision): array
    {
        return array_map(fn (array $rule): array => [
            'rule' => (string) $rule['rule'],
            'outcome' => self::outcomeLabel($rule['outcome']),
            'conditions' => $rule['criteria'] === [] ? ['None: applies to everyone left'] : array_map(
                fn (array $criterion): string => (PromotionRuleCriterion::CRITERIA[$criterion['criterion']][0] ?? $criterion['criterion']).": {$criterion['required']}; had {$criterion['actual']} ".($criterion['held'] ? '✓' : '✗'),
                $rule['criteria'],
            ),
            'result' => $rule['matched'] ? 'Decides' : 'Not met',
        ], $decision->criteria_report);
    }

    /**
     * @return array<int, array{evaluated: string, recommended: string, decided: ?string, applied: ?string, replaced: string}>
     */
    protected static function earlierRows(PromotionDecision $decision): array
    {
        $rows = [];
        $previous = $decision->supersedes;

        while ($previous !== null) {
            $rows[] = [
                'evaluated' => $previous->evaluated_at->format('j M Y, H:i'),
                'recommended' => self::outcomeLabel($previous->recommended_outcome),
                'decided' => match ($previous->status) {
                    PromotionDecision::REJECTED => 'Rejected '.$previous->decided_at?->format('j M Y'),
                    PromotionDecision::APPROVED, PromotionDecision::APPLIED => self::outcomeLabel($previous->outcome()).' '.$previous->decided_at?->format('j M Y'),
                    default => null,
                },
                'applied' => $previous->applied_at?->format('j M Y'),
                'replaced' => $previous->superseded_at?->format('j M Y, H:i') ?? '—',
            ];
            $previous = $previous->supersedes;
        }

        return $rows;
    }

    /**
     * Choosing an academic year, a department and one of its path's levels.
     *
     * @return array<int, Select>
     */
    public static function classFields(): array
    {
        $schoolId = auth()->user()->school_id;

        return [
            Select::make('academic_year')
                ->label('Academic year')
                ->options(fn (): array => AcademicSession::query()->where('school_id', $schoolId)->whereNotNull('academic_year')->orderByDesc('academic_year')->distinct()->pluck('academic_year', 'academic_year')->all())
                ->required()
                ->live(),
            Select::make('department_id')
                ->label('Department')
                ->options(fn (): array => Department::query()->where('school_id', $schoolId)->orderBy('name')->get()->mapWithKeys(fn (Department $department): array => [$department->id => $department->labelWithProgramme()])->all())
                ->searchable()
                ->required()
                ->live()
                ->afterStateUpdated(fn (Set $set) => $set('level_code', null)),
            Select::make('level_code')
                ->label('Level')
                ->options(fn (Get $get): array => collect(Department::query()->where('school_id', $schoolId)->find($get('department_id'))?->progressionPath?->levelCodes() ?? [])->mapWithKeys(fn (string $code): array => [$code => $code])->all())
                ->required()
                ->live(),
        ];
    }

    /**
     * Which report, for which year, department and level, in which format.
     *
     * @return array<int, mixed>
     */
    public static function reportFields(): array
    {
        return [
            Select::make('report')->options(GeneratePromotionReports::REPORTS)->default(GeneratePromotionReports::PROMOTION_LIST)->required(),
            ...self::classFields(),
            Radio::make('format')->options(['pdf' => 'PDF, to print and sign', 'xlsx' => 'Excel'])->default('pdf')->inline()->required(),
        ];
    }

    /**
     * A year, department and level to work out, with what stops it shown as
     * they are chosen.
     *
     * @return array<int, mixed>
     */
    public static function evaluateFields(): array
    {
        return [
            ...self::classFields(),
            Callout::make('Ready')
                ->description('Every semester of the year is finalized for this department and level.')
                ->success()
                ->visible(fn (Get $get): bool => self::yearStatus($get)['complete'] ?? false),
            Text::make('Not ready: every semester of the year has to be finalized')->weight('semibold')->color('danger')->visible(fn (Get $get): bool => (self::yearStatus($get)['missing'] ?? []) !== []),
            UnorderedList::make(fn (Get $get): array => array_map(fn (string $line): Text => Text::make($line)->color('danger'), self::yearStatus($get)['missing'] ?? []))->size('sm'),
        ];
    }

    /**
     * @return array{complete: bool, missing: array<int, string>}|null
     */
    protected static function yearStatus(Get $get): ?array
    {
        $department = Department::query()->where('school_id', auth()->user()->school_id)->find($get('department_id'));

        if ($department === null || blank($get('academic_year')) || blank($get('level_code'))) {
            return null;
        }

        $status = app(EvaluatePromotions::class)->yearStatus($department, (string) $get('level_code'), (string) $get('academic_year'));

        return ['complete' => $status['complete'], 'missing' => $status['missing']];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('school_id', auth()->user()->school_id);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPromotions::route('/'),
            'view' => ViewPromotion::route('/{record}'),
        ];
    }
}
