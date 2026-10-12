<?php

namespace App\Filament\Staff\Resources\CbtTests\Schemas;

use App\Models\AcademicSession;
use App\Models\CbtTest;
use App\Models\Course;
use Closure;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class CbtTestForm
{
    public static function configure(Schema $schema): Schema
    {
        // one column: "CBT details" on top, "Questions" below it (Filament's default is two side by side)
        return $schema
            ->columns(1)
            ->components([
                Section::make('CBT details')
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        Select::make('course_id')
                            ->label('Course')
                            ->options(fn (): array => Course::query()
                                ->where('school_id', auth()->user()->school_id)
                                ->orderBy('code')
                                ->get()
                                ->mapWithKeys(fn (Course $course): array => [$course->id => "{$course->code} — {$course->title}"])
                                ->all())
                            ->searchable()
                            ->required()
                            ->disabledOn('edit')
                            ->helperText('Every course of your school.'),
                        Select::make('academic_session_id')
                            ->label('Academic session')
                            ->options(function (): array {
                                $current = AcademicSession::currentFor(auth()->user()->school_id);
                                $sessions = collect([$current, $current?->siblingSemester()])->filter()->sortBy('semester');

                                return $sessions->mapWithKeys(fn (AcademicSession $session): array => [$session->id => $session->name])->all();
                            })
                            ->default(fn (): ?int => AcademicSession::currentFor(auth()->user()->school_id)?->id)
                            ->required()
                            ->disabledOn('edit')
                            ->helperText('The current session, and its other semester if one is linked - pick whichever one this CBT is actually for.'),
                        Select::make('type')
                            ->label('Type')
                            ->options([CbtTest::TYPE_TEST => 'Test / CA', CbtTest::TYPE_EXAM => 'Exam'])
                            ->required()
                            ->helperText('A test counts towards the student\'s CA; an exam counts towards the exam mark.'),
                        TextInput::make('title')
                            ->required()
                            ->maxLength(255)
                            ->rules([
                                fn (Get $get, ?CbtTest $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                                    $course = Course::find($record?->course_id ?? $get('course_id'));
                                    $sessionId = $record?->academic_session_id ?? $get('academic_session_id');

                                    if ($course && $sessionId && CbtTest::titleIsTaken($course->id, (int) $sessionId, (string) $value, $record?->id)) {
                                        $fail(CbtTest::titleTakenMessage((string) $value));
                                    }
                                },
                            ]),
                        TextInput::make('duration_minutes')
                            ->label('Duration (minutes)')
                            ->numeric()->integer()->minValue(1)->maxValue(600)
                            ->required(),
                        TextInput::make('max_score')
                            ->label('Counts out of (optional)')
                            ->numeric()->minValue(1)->maxValue(1000)
                            ->helperText('Leave blank to count out of the total marks of the questions. Otherwise scores are scaled to this maximum.'),
                        DateTimePicker::make('starts_at')
                            ->label('Opens at')
                            ->native(false)
                            ->seconds(false)
                            ->displayFormat('d M Y, h:i A')
                            ->helperText('Optional. Leave blank if the CBT has no fixed opening time.'),
                        DateTimePicker::make('ends_at')
                            ->label('Closes at')
                            ->native(false)
                            ->seconds(false)
                            ->displayFormat('d M Y, h:i A')
                            ->after('starts_at'),
                    ]),
                Section::make('While students take it')
                    ->columnSpanFull()
                    ->columns(2)
                    ->collapsible()
                    ->schema([
                        TextInput::make('violation_limit')
                            ->label('Times a student may leave the page')
                            ->numeric()->integer()->minValue(1)->maxValue(20)
                            ->placeholder(fn (Get $get): string => $get('type') === CbtTest::TYPE_EXAM ? '2 (exam default)' : '3 (test default)')
                            ->helperText('Switching tabs or windows is warned about, then the CBT is submitted automatically at this many. Leave blank for the default.'),
                        TextInput::make('sync_grace_seconds')
                            ->label('Seconds allowed after time is up')
                            ->numeric()->integer()->minValue(0)->maxValue(600)->default(90)->required()
                            ->helperText('Answers a student saved offline are still accepted for this long after the deadline, if they were made before it.'),
                        Toggle::make('shuffle_questions')->label('Shuffle the order of questions')->inline(false),
                        Toggle::make('shuffle_options')->label('Shuffle the order of options')->inline(false),
                    ]),
                Section::make('Questions')
                    ->columnSpanFull()
                    ->description('Upload a file of questions, add them one by one below, or both. Multiple choice or true/false; mark exactly one option as correct.')
                    ->schema([
                        FileUpload::make('questions_file')
                            ->label('Upload questions from a file (optional)')
                            ->helperText('Excel (.xlsx) or CSV, one question per row: Question, Type, Marks, Option A to F, Correct Answer. Use "Download question template" at the top of this page. The file is checked when you save, and any problem rows are listed by row number.')
                            ->acceptedFileTypes([
                                'text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel',
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            ])
                            ->disk('local')
                            ->directory('cbt-imports')
                            ->visibility('private')
                            ->maxSize(5120)
                            ->live()
                            ->visibleOn('create')
                            ->columnSpanFull(),
                        Repeater::make('questions')
                            ->relationship()
                            ->orderColumn('order')
                            ->defaultItems(0)
                            ->minItems(fn (Get $get): int => filled($get('questions_file')) ? 0 : 1)
                            ->addActionLabel('Add question')
                            ->itemLabel(fn (array $state): ?string => filled($state['question_text'] ?? null) ? str($state['question_text'])->limit(60)->toString() : null)
                            ->collapsible()
                            ->schema([
                                Textarea::make('question_text')
                                    ->label('Question')
                                    ->required()
                                    ->rows(2),
                                Select::make('type')
                                    ->label('Question type')
                                    ->options(['mcq' => 'Multiple choice', 'true_false' => 'True / False'])
                                    ->default('mcq')
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function (?string $state, Set $set): void {
                                        if ($state === 'true_false') {
                                            $set('options', [
                                                ['option_text' => 'True', 'is_correct' => true],
                                                ['option_text' => 'False', 'is_correct' => false],
                                            ]);
                                        }
                                    }),
                                TextInput::make('marks')
                                    ->numeric()->integer()->minValue(1)->maxValue(100)->default(1)
                                    ->required(),
                                Repeater::make('options')
                                    ->relationship()
                                    ->orderColumn('order')
                                    ->minItems(2)
                                    ->maxItems(fn (Get $get): int => $get('type') === 'true_false' ? 2 : 6)
                                    ->addable(fn (Get $get): bool => $get('type') !== 'true_false')
                                    ->deletable(fn (Get $get): bool => $get('type') !== 'true_false')
                                    ->addActionLabel('Add option')
                                    ->columns(2)
                                    ->columnSpanFull()
                                    ->rules([
                                        fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                            if (collect($value)->where('is_correct', true)->count() !== 1) {
                                                $fail('Mark exactly one option as correct.');
                                            }
                                        },
                                    ])
                                    ->schema([
                                        TextInput::make('option_text')
                                            ->label('Option')
                                            ->required()
                                            ->maxLength(255)
                                            ->readOnly(fn (Get $get): bool => $get('../../type') === 'true_false'),
                                        Toggle::make('is_correct')
                                            ->label('Correct answer')
                                            ->inline(false),
                                    ]),
                            ]),
                    ]),
            ]);
    }
}
