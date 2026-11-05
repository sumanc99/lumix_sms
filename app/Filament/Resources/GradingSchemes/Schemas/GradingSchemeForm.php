<?php

namespace App\Filament\Resources\GradingSchemes\Schemas;

use App\Actions\Results\Engine\RoundingMode;
use App\Actions\Results\ValidateGradingScheme;
use App\Models\ClassificationBand;
use App\Models\GradingScheme;
use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class GradingSchemeForm
{
    public static function configure(Schema $schema): Schema
    {
        $decimals = [0 => 'Whole numbers', 1 => '1 decimal place', 2 => '2 decimal places'];

        return $schema
            ->columns(1)
            ->components([
                Section::make('Scheme')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255)
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule) => $rule->where('school_id', auth()->user()->school_id),
                            )
                            ->columnSpanFull(),
                        TextInput::make('course_total_score')
                            ->label('Course total')
                            ->numeric()
                            ->required()
                            ->default(100)
                            ->helperText('What a course\'s assessments must add up to. Results are refused for a course whose assessments add up to anything else.'),
                        TextInput::make('max_grade_point')
                            ->label('Maximum grade point')
                            ->numeric()
                            ->required()
                            ->helperText('e.g. 5 or 4.'),
                        Select::make('score_precision')
                            ->label('Round course scores to')
                            ->options($decimals)
                            ->default(0)
                            ->required()
                            ->selectablePlaceholder(false)
                            ->helperText('A course score is rounded to this before its grade is looked up.'),
                        Select::make('score_rounding')
                            ->label('Score rounding')
                            ->options(RoundingMode::options())
                            ->default(RoundingMode::HalfUp->value)
                            ->required()
                            ->selectablePlaceholder(false),
                        Select::make('result_decimals')
                            ->label('Round GPA and CGPA to')
                            ->options($decimals)
                            ->default(2)
                            ->required()
                            ->selectablePlaceholder(false),
                        Select::make('result_rounding')
                            ->label('GPA rounding')
                            ->options(RoundingMode::options())
                            ->default(RoundingMode::HalfUp->value)
                            ->required()
                            ->selectablePlaceholder(false),
                    ]),
                Section::make('Grade bands')
                    ->description('Together the bands must cover every score from 0 to the course total, with no gaps or overlaps. They are sorted by score when saved.')
                    ->schema([
                        Repeater::make('bands')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make('Grade')->markAsRequired(),
                                TableColumn::make('From score')->markAsRequired(),
                                TableColumn::make('To score')->markAsRequired(),
                                TableColumn::make('Grade point')->markAsRequired(),
                                TableColumn::make('Pass'),
                                TableColumn::make('Remark'),
                            ])
                            ->schema([
                                TextInput::make('label')->required()->maxLength(20),
                                TextInput::make('min_score')->numeric()->required(),
                                TextInput::make('max_score')->numeric()->required(),
                                TextInput::make('grade_point')->numeric()->required(),
                                Toggle::make('is_pass'),
                                TextInput::make('remark')->maxLength(255),
                            ])
                            ->defaultItems(0)
                            ->reorderable(false)
                            ->addActionLabel('Add band')
                            // every rule about the scheme as a whole, shown here before anything is saved
                            ->rules([fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                $problems = app(ValidateGradingScheme::class)->problems([
                                    'course_total_score' => $get('course_total_score'),
                                    'score_precision' => $get('score_precision'),
                                    'score_rounding' => $get('score_rounding'),
                                    'max_grade_point' => $get('max_grade_point'),
                                    'result_decimals' => $get('result_decimals'),
                                    'result_rounding' => $get('result_rounding'),
                                    'bands' => (array) $value,
                                    'classification_bands' => (array) $get('classification_bands'),
                                ]);

                                foreach ($problems as $problem) {
                                    $fail($problem);
                                }
                            }]),
                    ]),
                Section::make('Classes')
                    ->description('CGPA ranges and the class they earn, e.g. First Class 4.50-5.00. Ranges of one kind must not overlap or leave gaps between them.')
                    ->schema([
                        Repeater::make('classification_bands')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make('Kind')->markAsRequired(),
                                TableColumn::make('Class')->markAsRequired(),
                                TableColumn::make('From CGPA')->markAsRequired(),
                                TableColumn::make('To CGPA')->markAsRequired(),
                            ])
                            ->schema([
                                Select::make('kind')
                                    ->options(array_map('ucfirst', ClassificationBand::KINDS))
                                    ->default('final')
                                    ->required()
                                    ->selectablePlaceholder(false),
                                TextInput::make('label')->required()->maxLength(255),
                                TextInput::make('min_cgpa')->numeric()->required(),
                                TextInput::make('max_cgpa')->numeric()->required(),
                            ])
                            ->defaultItems(0)
                            ->reorderable(false)
                            ->addActionLabel('Add class'),
                    ]),
                Section::make('Confirmation')
                    ->schema([
                        Text::make(GradingScheme::LOCKED_MESSAGE)
                            ->color('warning')
                            ->visible(fn (?GradingScheme $record): bool => $record?->isLocked() ?? false),
                        Text::make(fn (?GradingScheme $record): string => $record?->isConfirmed()
                            ? 'Confirmed by '.($record->confirmer?->name ?? 'a former user').' on '.$record->confirmed_at->format('j M Y, H:i').'. Saving changed values clears this unless you tick the box again.'
                            : 'Not confirmed yet. A result policy can only use a confirmed scheme.'),
                        Toggle::make('values_confirmed')
                            ->label('The school has checked every value above, and they are correct')
                            ->default(false),
                    ]),
            ]);
    }
}
