<?php

namespace App\Filament\Resources\PromotionRuleSets\Schemas;

use App\Actions\Results\ValidatePromotionRuleSet;
use App\Models\PromotionRule;
use App\Models\PromotionRuleCriterion;
use App\Models\PromotionRuleSet;
use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class PromotionRuleSetForm
{
    /**
     * Where a student usually goes and what happens to their status, for
     * each outcome; filled in when an outcome is picked, and still editable.
     */
    private const OUTCOME_DEFAULTS = [
        'promote' => ['next', null],
        'probation' => ['next', null],
        'repeat' => ['stay', null],
        'withdraw' => ['none', 'withdrawn'],
    ];

    public static function configure(Schema $schema): Schema
    {
        $label = fn (string $criterion): string => PromotionRuleCriterion::CRITERIA[$criterion][0];

        return $schema
            ->columns(1)
            ->components([
                Section::make('Rule set')
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255)
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule) => $rule->where('school_id', auth()->user()->school_id),
                            ),
                    ]),
                Section::make('Rules')
                    ->description('At the end of each academic year the rules are tried from the top. The first rule whose conditions all hold decides the student\'s outcome. The last rule has no conditions: it is the outcome for everyone else. Drag rules to change their order.')
                    ->schema([
                        Repeater::make('rules')
                            ->hiddenLabel()
                            ->schema([
                                Select::make('outcome')
                                    ->options(PromotionRule::OUTCOMES)
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function (?string $state, Set $set): void {
                                        [$movement, $status] = self::OUTCOME_DEFAULTS[$state] ?? [null, null];
                                        $set('level_movement', $movement);
                                        $set('sets_academic_status', $status);
                                    }),
                                Select::make('level_movement')
                                    ->label('Student goes to')
                                    ->options(PromotionRule::LEVEL_MOVEMENTS)
                                    ->required()
                                    ->helperText('On the final level of their path, only Promote graduates a student; any other outcome keeps them on the final level for another year.'),
                                Select::make('sets_academic_status')
                                    ->label('Status')
                                    ->options(PromotionRule::SETS_STATUSES)
                                    ->placeholder('Keep as it is'),
                                Fieldset::make('Conditions (all must hold; leave blank to not use)')
                                    ->columnSpanFull()
                                    ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                                    ->schema([
                                        TextInput::make('min_cgpa')->label($label('min_cgpa'))->numeric(),
                                        TextInput::make('min_earned_units')->label($label('min_earned_units'))->numeric()->integer(),
                                        TextInput::make('min_earned_ratio')->label($label('min_earned_ratio'))->numeric()->suffix('%'),
                                        TextInput::make('max_failed_courses')->label($label('max_failed_courses'))->numeric()->integer(),
                                        TextInput::make('max_outstanding_units')->label($label('max_outstanding_units'))->numeric()->integer(),
                                        Select::make('previous_session_outcome')->label($label('previous_session_outcome'))->options(PromotionRule::OUTCOMES),
                                        TextInput::make('must_pass_courses')->label($label('must_pass_courses'))->placeholder('e.g. GST101, GST102')->columnSpan(['default' => 1, 'md' => 2]),
                                    ]),
                            ])
                            ->columns(3)
                            ->itemLabel(fn (array $state): string => (PromotionRule::OUTCOMES[$state['outcome'] ?? ''] ?? 'New rule').(collect(PromotionRuleCriterion::CRITERIA)->keys()->contains(fn (string $key): bool => filled($state[$key] ?? null)) ? '' : ' (everyone else)'))
                            ->collapsible()
                            ->defaultItems(0)
                            ->addActionLabel('Add rule')
                            ->rules([fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                foreach (app(ValidatePromotionRuleSet::class)->problems(['rules' => array_values((array) $value)]) as $problem) {
                                    $fail($problem);
                                }
                            }]),
                    ]),
                Section::make('Confirmation')
                    ->schema([
                        Text::make(PromotionRuleSet::LOCKED_MESSAGE)
                            ->color('warning')
                            ->visible(fn (?PromotionRuleSet $record): bool => $record?->isLocked() ?? false),
                        Text::make(fn (?PromotionRuleSet $record): string => $record?->isConfirmed()
                            ? 'Confirmed by '.($record->confirmer?->name ?? 'a former user').' on '.$record->confirmed_at->format('j M Y, H:i').'. Saving changed rules clears this unless you tick the box again.'
                            : 'Not confirmed yet. A result policy can only use a confirmed rule set.'),
                        Toggle::make('values_confirmed')
                            ->label('The school has checked these rules, and they are correct')
                            ->default(false),
                    ]),
            ]);
    }
}
