<?php

namespace App\Filament\Resources\ScoreAdjustments;

use App\Actions\Results\ManageScoreAdjustments;
use App\Filament\Resources\ScoreAdjustments\Pages\ListScoreAdjustments;
use App\Filament\Resources\ScoreAdjustments\Pages\ViewScoreAdjustment;
use App\Filament\Resources\ScoreAdjustments\Tables\ScoreAdjustmentsTable;
use App\Models\AcademicSession;
use App\Models\Assessment;
use App\Models\AssessmentResult;
use App\Models\Course;
use App\Models\CourseRegistration;
use App\Models\ScoreAdjustment;
use App\Models\ScoreAdjustmentBatch;
use App\Models\Student;
use BackedEnum;
use DomainException;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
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
 * Corrections and moderations: asking for them, the queue waiting for a
 * decision, and the history. Every check is ManageScoreAdjustments'; these
 * screens only show what it works out.
 */
class ScoreAdjustmentResource extends Resource
{
    protected static ?string $model = ScoreAdjustmentBatch::class;

    protected static ?string $slug = 'score-adjustments';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Results';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Score adjustments';

    protected static ?string $modelLabel = 'score adjustment';

    /** @var array<string, array<string, mixed>|string|null> */
    private static array $previews = [];

    public static function table(Table $table): Table
    {
        return ScoreAdjustmentsTable::configure($table);
    }

    public static function getNavigationBadge(): ?string
    {
        $waiting = static::getEloquentQuery()->where('status', ScoreAdjustmentBatch::PENDING)->count();

        return $waiting > 0 ? (string) $waiting : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Waiting for a decision';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Callout::make('Another person has to approve this')
                    ->description(fn (ScoreAdjustmentBatch $record): string => app(ManageScoreAdjustments::class)->selfApprovalAllowed($record)
                        ? 'It turns a fail into a pass and you asked for it. The school lets you approve it yourself, with a reason and a confirmation; it is then listed as self-approved.'
                        : 'It turns a fail into a pass and you asked for it.')
                    ->warning()
                    ->visible(fn (ScoreAdjustmentBatch $record): bool => $record->isPending() && app(ManageScoreAdjustments::class)->needsSecondPerson($record, auth()->user())),
                Section::make('Adjustment')
                    ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                    ->columns(['default' => 2, 'md' => 4])
                    ->schema([
                        TextEntry::make('kind')->badge()->color('gray')->formatStateUsing(fn (string $state): string => ScoreAdjustmentBatch::KINDS[$state] ?? $state),
                        TextEntry::make('course.code')->label('Course')->helperText(fn (ScoreAdjustmentBatch $record): string => $record->course->title),
                        TextEntry::make('academicSession.name')->label('Session'),
                        TextEntry::make('status')->badge()->formatStateUsing(fn (string $state): string => ScoreAdjustmentBatch::STATUSES[$state] ?? $state)->color(fn (string $state): string => self::statusColor($state)),
                        TextEntry::make('reason')->columnSpan(['default' => 2, 'md' => 4]),
                        TextEntry::make('requested_at')->label('Asked for')->dateTime('j M Y, H:i')->helperText(fn (ScoreAdjustmentBatch $record): ?string => $record->requester?->name),
                        TextEntry::make('crosses_pass_threshold')
                            ->label('Fail → pass')
                            ->badge()
                            ->state(fn (ScoreAdjustmentBatch $record): string => match (true) {
                                $record->self_approved => 'Self-approved',
                                $record->crosses_pass_threshold => 'Yes',
                                default => 'No',
                            })
                            ->color(fn (string $state): string => $state === 'No' ? 'gray' : 'warning'),
                        TextEntry::make('decided_at')->label('Decided')->dateTime('j M Y, H:i')->placeholder('—')->helperText(fn (ScoreAdjustmentBatch $record): ?string => $record->decider?->name),
                        TextEntry::make('decision_note')->label('Decision note')->placeholder('—'),
                        TextEntry::make('self_approval_reason')
                            ->label('Why it was approved by the person who asked')
                            ->columnSpan(['default' => 2, 'md' => 4])
                            ->visible(fn (ScoreAdjustmentBatch $record): bool => $record->self_approved),
                    ]),
                Section::make('Students')
                    ->icon(Heroicon::OutlinedUsers)
                    ->description(fn (ScoreAdjustmentBatch $record): string => $record->kind === ScoreAdjustmentBatch::MODERATION
                        ? 'Moderation goes on the course total when results are compiled; the marks stay as they are.'
                        : 'Approving changes the mark; compiled results it changes become out of date.')
                    ->schema([
                        RepeatableEntry::make('adjustedStudents')
                            ->hiddenLabel()
                            ->state(fn (ScoreAdjustmentBatch $record): array => self::itemRows($record))
                            ->table([
                                TableColumn::make('Student'), TableColumn::make('Change'), TableColumn::make('Course total'),
                                TableColumn::make('Grade'), TableColumn::make('Notes'),
                            ])
                            ->schema([
                                TextEntry::make('student')->weight('semibold'),
                                TextEntry::make('change'),
                                TextEntry::make('total'),
                                TextEntry::make('grade')->weight('semibold'),
                                TextEntry::make('notes')->badge()->color(fn (string $state): string => $state === 'Fail → pass' ? 'warning' : 'gray')->placeholder('—'),
                            ]),
                    ]),
            ]);
    }

    /**
     * @return array<int, array{student: string, change: string, total: string, grade: string, notes: array<int, string>}>
     */
    protected static function itemRows(ScoreAdjustmentBatch $batch): array
    {
        $adjustments = app(ManageScoreAdjustments::class);

        return $batch->items()
            ->with(['student', 'assessment', 'registration.course', 'registration.academicSession'])
            ->get()
            ->sortBy('student.matric_number')
            ->map(function (ScoreAdjustment $item) use ($batch, $adjustments): array {
                $gap = null;

                if ($batch->isPending()) {
                    try {
                        $gap = $adjustments->gapToPass($item);
                    } catch (DomainException) {
                        $gap = null;
                    }
                }

                return [
                    'student' => "{$item->student->name} ({$item->student->matric_number})",
                    'change' => $batch->kind === ScoreAdjustmentBatch::CORRECTION
                        ? "{$item->assessment?->title}: ".($item->original_score ?? 'no mark').' → '.$item->new_score
                        : self::signed((string) $item->delta),
                    'total' => "{$item->original_total} → {$item->new_total}",
                    'grade' => "{$item->original_grade} → {$item->new_grade}",
                    'notes' => array_values(array_filter([
                        $item->crosses_pass_threshold ? 'Fail → pass' : null,
                        $gap === null ? null : "{$gap} short of a pass",
                    ])),
                ];
            })
            ->values()
            ->all();
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            ScoreAdjustmentBatch::APPROVED => 'success',
            ScoreAdjustmentBatch::REJECTED => 'danger',
            default => 'warning',
        };
    }

    public static function signed(string $delta): string
    {
        return str_starts_with($delta, '-') ? $delta : "+{$delta}";
    }

    /**
     * One student's mark, the new mark and why, with what it changes shown
     * as it is typed.
     *
     * @return array<int, mixed>
     */
    public static function correctionFields(): array
    {
        $schoolId = auth()->user()->school_id;

        return [
            Select::make('student_id')
                ->label('Student')
                ->searchable()
                ->getSearchResultsUsing(fn (string $search): array => Student::query()
                    ->where('school_id', $schoolId)
                    ->where(fn (Builder $query) => $query->where('name', 'like', "%{$search}%")->orWhere('matric_number', 'like', "%{$search}%"))
                    ->orderBy('matric_number')
                    ->limit(50)
                    ->get()
                    ->mapWithKeys(fn (Student $student): array => [$student->id => "{$student->name} ({$student->matric_number})"])
                    ->all())
                ->getOptionLabelUsing(fn ($value): ?string => ($student = Student::query()->where('school_id', $schoolId)->find($value)) ? "{$student->name} ({$student->matric_number})" : null)
                ->required()
                ->live()
                ->afterStateUpdated(fn (Set $set) => $set('course_registration_id', null)),
            Select::make('course_registration_id')
                ->label('Course')
                ->options(fn (Get $get): array => CourseRegistration::query()
                    ->where('student_id', $get('student_id'))
                    ->whereHas('student', fn (Builder $query) => $query->where('school_id', $schoolId))
                    ->where('status', 'approved')
                    ->with(['course', 'academicSession'])
                    ->get()
                    ->sortByDesc(fn (CourseRegistration $registration): int => $registration->academicSession->semesterOrder() ?? 0)
                    ->mapWithKeys(fn (CourseRegistration $registration): array => [$registration->id => "{$registration->course->code} — {$registration->course->title} ({$registration->academicSession->name})"])
                    ->all())
                ->required()
                ->live()
                ->afterStateUpdated(fn (Set $set) => $set('assessment_id', null)),
            Select::make('assessment_id')
                ->label('Assessment')
                ->options(function (Get $get): array {
                    $registration = self::registration($get('course_registration_id'), $get('student_id'));

                    if ($registration === null) {
                        return [];
                    }

                    $marks = AssessmentResult::query()->where('course_registration_id', $registration->id)->pluck('score', 'assessment_id');

                    return Assessment::query()
                        ->where('course_id', $registration->course_id)
                        ->where('academic_session_id', $registration->academic_session_id)
                        ->orderBy('id')
                        ->get()
                        ->mapWithKeys(fn (Assessment $assessment): array => [$assessment->id => "{$assessment->title} (out of ".number_format((float) $assessment->max_score, 2).') — now '.($marks->has($assessment->id) ? ($marks[$assessment->id] === null ? 'absent' : number_format((float) $marks[$assessment->id], 2)) : 'no mark')])
                        ->all();
                })
                ->required()
                ->live(),
            TextInput::make('new_score')
                ->label('Corrected mark')
                ->numeric()
                ->minValue(0)
                ->required()
                ->live(onBlur: true),
            Callout::make('What it changes')
                ->description(fn (Get $get): string => is_array($preview = self::correctionPreview($get)) ? self::describeCorrection($preview) : (string) $preview)
                ->status(fn (Get $get): string => match (true) {
                    ! is_array($preview = self::correctionPreview($get)) => 'danger',
                    $preview['crosses_pass_threshold'] => 'warning',
                    default => 'info',
                })
                ->visible(fn (Get $get): bool => self::correctionPreview($get) !== null),
            Textarea::make('reason')->required()->rows(2)->helperText('Recorded with the change, e.g. "Exam script re-marked: 25, not 20".'),
        ];
    }

    /**
     * A course, a session, the marks to add or take away and who from, with
     * what it changes shown as it is typed.
     *
     * @return array<int, mixed>
     */
    public static function moderationFields(bool $approveNow = false): array
    {
        $schoolId = auth()->user()->school_id;

        return [
            Select::make('academic_session_id')
                ->label('Session')
                ->options(fn (): array => AcademicSession::query()->where('school_id', $schoolId)->orderByDesc('starts_on')->pluck('name', 'id')->all())
                ->default(fn (): ?int => AcademicSession::currentFor($schoolId)?->id)
                ->required()
                ->live()
                ->afterStateUpdated(fn (Set $set) => $set('registration_ids', [])),
            Select::make('course_id')
                ->label('Course')
                ->searchable()
                ->options(fn (): array => Course::query()->where('school_id', $schoolId)->with('department')->orderBy('code')->get()
                    ->mapWithKeys(fn (Course $course): array => [$course->id => "{$course->code} — {$course->title}".($course->department ? " ({$course->department->name})" : '')])
                    ->all())
                ->required()
                ->live()
                ->afterStateUpdated(fn (Set $set) => $set('registration_ids', [])),
            TextInput::make('delta')
                ->label('Marks')
                ->placeholder('+3 or -2')
                ->helperText('Added to each course total; start with "-" to take marks away. At most 2 decimals.')
                ->regex('/^\s*[+-]?\d+(\.\d{1,2})?\s*$/')
                ->required()
                ->live(onBlur: true),
            Radio::make('who')
                ->label('Students')
                ->options(['everyone' => 'Everyone approved for the course this session', 'chosen' => 'Only the students I choose'])
                ->helperText('When adding marks to everyone, students already passing the course are left out.')
                ->default('everyone')
                ->required()
                ->live(),
            Select::make('registration_ids')
                ->label('Choose students')
                ->multiple()
                ->searchable()
                ->options(fn (Get $get): array => CourseRegistration::query()
                    ->where('course_id', $get('course_id'))
                    ->where('academic_session_id', $get('academic_session_id'))
                    ->whereHas('course', fn (Builder $query) => $query->where('school_id', $schoolId))
                    ->where('status', 'approved')
                    ->with('student')
                    ->get()
                    ->sortBy('student.matric_number')
                    ->mapWithKeys(fn (CourseRegistration $registration): array => [$registration->id => "{$registration->student->name} ({$registration->student->matric_number})"])
                    ->all())
                ->visible(fn (Get $get): bool => $get('who') === 'chosen')
                ->required(fn (Get $get): bool => $get('who') === 'chosen')
                ->live(),
            Callout::make('What it changes')
                ->description(fn (Get $get): string => is_array($preview = self::moderationPreview($get)) ? self::describeModeration($preview, $approveNow) : (string) $preview)
                ->status(fn (Get $get): string => match (true) {
                    ! is_array($preview = self::moderationPreview($get)) || $preview['problems'] !== [] => 'danger',
                    collect($preview['items'])->contains('crosses_pass_threshold', true) => 'warning',
                    default => 'info',
                })
                ->visible(fn (Get $get): bool => self::moderationPreview($get) !== null),
            Text::make('Not possible for these students (nothing is clamped, so it would be refused)')
                ->weight('semibold')
                ->color('danger')
                ->visible(fn (Get $get): bool => is_array($preview = self::moderationPreview($get)) && $preview['problems'] !== []),
            UnorderedList::make(fn (Get $get): array => array_map(
                fn (string $line): Text => Text::make($line)->color('danger'),
                is_array($preview = self::moderationPreview($get)) ? $preview['problems'] : [],
            ))->size('sm'),
            Textarea::make('reason')->required()->rows(2)->helperText('Recorded with the moderation, e.g. "Exam was harder than intended".'),
        ];
    }

    /**
     * The chosen registration, only if it is the chosen student's in this school.
     */
    public static function registration(mixed $registrationId, mixed $studentId): ?CourseRegistration
    {
        return CourseRegistration::query()
            ->whereKey($registrationId)
            ->where('student_id', $studentId)
            ->whereHas('student', fn (Builder $query) => $query->where('school_id', auth()->user()->school_id))
            ->with(['course', 'academicSession'])
            ->first();
    }

    /**
     * @return array<string, mixed>|string|null the preview, why it isn't possible, or null until enough is chosen
     */
    protected static function correctionPreview(Get $get): array|string|null
    {
        $registration = self::registration($get('course_registration_id'), $get('student_id'));
        $assessment = $registration === null ? null : Assessment::query()->where('course_id', $registration->course_id)->find($get('assessment_id'));

        if ($assessment === null || blank($get('new_score'))) {
            return null;
        }

        // the form asks for this several times per render: work it out once per request and choice
        $key = spl_object_id(request()).'|c|'.$registration->id.'|'.$assessment->id.'|'.$get('new_score');

        if (! array_key_exists($key, self::$previews)) {
            try {
                self::$previews[$key] = app(ManageScoreAdjustments::class)->previewCorrection($registration, $assessment, (string) $get('new_score'));
            } catch (DomainException $exception) {
                self::$previews[$key] = $exception->getMessage();
            }
        }

        return self::$previews[$key];
    }

    /**
     * @return array<string, mixed>|string|null the preview, why it isn't possible, or null until enough is chosen
     */
    protected static function moderationPreview(Get $get): array|string|null
    {
        $schoolId = auth()->user()->school_id;
        $course = Course::query()->where('school_id', $schoolId)->find($get('course_id'));
        $session = AcademicSession::query()->where('school_id', $schoolId)->find($get('academic_session_id'));
        $chosen = $get('who') === 'chosen' ? array_map('intval', (array) $get('registration_ids')) : null;

        if ($course === null || $session === null || blank($get('delta')) || $chosen === []) {
            return null;
        }

        $key = spl_object_id(request()).'|m|'.$course->id.'|'.$session->id.'|'.$get('delta').'|'.json_encode($chosen);

        if (! array_key_exists($key, self::$previews)) {
            try {
                self::$previews[$key] = app(ManageScoreAdjustments::class)->previewModeration($course, $session, (string) $get('delta'), $chosen);
            } catch (DomainException $exception) {
                self::$previews[$key] = $exception->getMessage();
            }
        }

        return self::$previews[$key];
    }

    /**
     * @param  array<string, mixed>  $preview
     */
    protected static function describeCorrection(array $preview): string
    {
        $text = 'Mark '.($preview['original_score'] ?? 'none')." → {$preview['new_score']}. Course total {$preview['original_total']} ({$preview['original_grade']}) → {$preview['new_total']} ({$preview['new_grade']}).";

        if ($preview['crosses_pass_threshold']) {
            return $text.' This turns a fail into a pass, so it needs a second person to approve it.';
        }

        return $preview['gap_to_pass'] === null ? $text : $text." Still a fail, {$preview['gap_to_pass']} short of a pass (shown only; nothing is added to reach it).";
    }

    /**
     * @param  array<string, mixed>  $preview
     */
    protected static function describeModeration(array $preview, bool $approveNow = false): string
    {
        $crossing = collect($preview['items'])->where('crosses_pass_threshold', true);
        $text = count($preview['items'])." student(s) can be moderated. The largest moderation allowed (with any already approved) is {$preview['largest']}.";

        if ($crossing->isNotEmpty()) {
            $text .= " It turns a fail into a pass for {$crossing->count()}: ".$crossing->map(fn (array $item): string => "{$item['student']} {$item['original_grade']} → {$item['new_grade']}")->implode('; ').'.'
                .($approveNow ? ' You approve it yourself, so it is listed as self-approved.' : ' It needs a second person to approve it.');
        }

        return $text;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('school_id', auth()->user()->school_id);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScoreAdjustments::route('/'),
            'view' => ViewScoreAdjustment::route('/{record}'),
        ];
    }
}
