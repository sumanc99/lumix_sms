<?php

namespace App\Filament\Staff\Pages;

use App\Actions\Results\Engine\Scaled;
use App\Models\ClassificationBand;
use App\Models\Course;
use App\Models\CourseEquivalenceGroup;
use App\Models\Department;
use App\Models\GradingScheme;
use App\Models\GradingSchemeBand;
use App\Models\PromotionRule;
use App\Models\PromotionRuleCriterion;
use App\Models\PromotionRuleSet;
use App\Models\ResultPolicy;
use App\Models\ResultPolicyVersion;
use App\Models\SchoolResultSetting;
use App\Models\UserRole;
use BackedEnum;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmptyState;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

/**
 * Everything the school's results are worked out with, for the Exam Officer
 * to see but not change: result policies and their versions, grading schemes,
 * promotion rules and the workflow settings. The Admin sets them up in the
 * admin panel.
 */
class ResultSetup extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Result setup';

    protected static ?string $title = 'Result setup';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->isAdmin() || $user->isExamOfficer());
    }

    public function getSubheading(): string
    {
        return 'What the school\'s results are worked out with. Read-only: the Admin changes it in the admin panel.';
    }

    public function content(Schema $schema): Schema
    {
        $schoolId = (int) auth()->user()->school_id;

        $policies = ResultPolicy::query()->where('school_id', $schoolId)->orderBy('scope_key')->with(['versions.gradingScheme', 'versions.promotionRuleSet', 'versions.activator'])->get();
        $schemes = GradingScheme::query()->where('school_id', $schoolId)->orderBy('name')->with(['bands', 'classificationBands', 'confirmer'])->get();
        $equivalences = CourseEquivalenceGroup::query()->where('school_id', $schoolId)->orderBy('name')->with('courses.department')->get();
        $ruleSets = PromotionRuleSet::query()->where('school_id', $schoolId)->orderBy('name')->with(['rules.criteria', 'confirmer'])->get();

        return $schema->components([
            Tabs::make('Result setup')
                ->persistTabInQueryString()
                ->tabs([
                    Tab::make('Result policies')
                        ->icon(Heroicon::OutlinedScale)
                        ->badge($policies->count())
                        ->schema($this->policies($policies)),
                    Tab::make('Grading schemes')
                        ->icon(Heroicon::OutlinedCalculator)
                        ->badge($schemes->count())
                        ->schema($this->schemes($schemes)),
                    Tab::make('Promotion rules')
                        ->icon(Heroicon::OutlinedArrowUpCircle)
                        ->badge($ruleSets->count())
                        ->schema($this->ruleSets($ruleSets)),
                    Tab::make('Course equivalences')
                        ->icon(Heroicon::OutlinedLink)
                        ->badge($equivalences->count())
                        ->schema($this->equivalences($equivalences)),
                    Tab::make('Workflow')
                        ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
                        ->schema($this->workflow(SchoolResultSetting::forSchool($schoolId))),
                ]),
        ]);
    }

    /**
     * @param  Collection<int, ResultPolicy>  $policies
     * @return array<int, Component>
     */
    protected function policies(Collection $policies): array
    {
        if ($policies->isEmpty()) {
            return [$this->emptyState('No result policies yet', 'The Admin sets them up under Result policies.', Heroicon::OutlinedScale)];
        }

        return [
            Callout::make('Which rules apply')
                ->description('A Degree or Diploma policy is used for that programme when it has a version in force; otherwise the school default. A version is in force from its academic year until a later version\'s.')
                ->info(),
            ...$policies->map(function (ResultPolicy $policy): Section {
                $inForce = $policy->versions->where('status', ResultPolicyVersion::ACTIVE)->sortByDesc('effective_from_year')->first();

                return Section::make($policy->scopeLabel())
                    ->icon(Heroicon::OutlinedScale)
                    ->description($inForce !== null
                        ? "Latest in force: v{$inForce->version_number} from {$inForce->effective_from_academic_year}"
                        : 'No version in force yet')
                    ->afterHeader([$this->badge($inForce !== null ? 'In force' : 'Not in force', $inForce !== null ? 'success' : 'gray')])
                    ->collapsible()
                    ->schema([
                        RepeatableEntry::make('versions')
                            ->hiddenLabel()
                            ->state($policy->versions->map(fn (ResultPolicyVersion $version): array => [
                                'version' => "v{$version->version_number}",
                                'status' => $version->status,
                                'from' => $version->effective_from_academic_year ?? '—',
                                'scheme' => $version->gradingScheme->name,
                                'rules' => $version->promotionRuleSet->name,
                                'repeat' => ResultPolicyVersion::REPEAT_POLICIES[$version->repeat_policy] ?? $version->repeat_policy,
                                'missing' => $version->missing_score_policy === 'fail' ? 'Counts as 0' : 'Incomplete',
                                'moderation' => $this->mark($version->max_moderation_delta).' marks',
                                'electives' => $version->failed_electives_outstanding,
                            ])->all())
                            // one card per version: nine facts don't fit a table row
                            ->schema([
                                Grid::make(['default' => 2, 'md' => 4])->schema([
                                    TextEntry::make('version')->label('Version')->weight('bold'),
                                    TextEntry::make('status')
                                        ->label('Status')
                                        ->badge()
                                        ->formatStateUsing(fn (string $state): string => ResultPolicyVersion::STATUSES[$state] ?? $state)
                                        ->color(fn (string $state): string => match ($state) {
                                            ResultPolicyVersion::ACTIVE => 'success',
                                            ResultPolicyVersion::DRAFT => 'warning',
                                            default => 'gray',
                                        }),
                                    TextEntry::make('from')->label('In force from'),
                                    TextEntry::make('moderation')->label('Largest moderation'),
                                    TextEntry::make('scheme')->label('Grading scheme')->icon(Heroicon::OutlinedCalculator),
                                    TextEntry::make('rules')->label('Promotion rules')->icon(Heroicon::OutlinedArrowUpCircle),
                                    TextEntry::make('repeat')->label('Repeated course counts'),
                                    TextEntry::make('missing')->label('Missing mark'),
                                    IconEntry::make('electives')->label('Failed elective stays outstanding')->boolean(),
                                ]),
                            ]),
                    ]);
            })->all(),
        ];
    }

    /**
     * @param  Collection<int, GradingScheme>  $schemes
     * @return array<int, Component>
     */
    protected function schemes(Collection $schemes): array
    {
        if ($schemes->isEmpty()) {
            return [$this->emptyState('No grading schemes yet', 'The Admin sets them up under Grading schemes.', Heroicon::OutlinedCalculator)];
        }

        return $schemes->map(fn (GradingScheme $scheme): Section => Section::make($scheme->name)
            ->icon(Heroicon::OutlinedCalculator)
            ->description($this->confirmation($scheme))
            ->afterHeader([$this->confirmedBadge($scheme)])
            ->collapsible()
            ->schema([
                Grid::make(['default' => 2, 'lg' => 4])->schema([
                    TextEntry::make('total')->label('Course total')->state($this->mark($scheme->course_total_score)),
                    TextEntry::make('max_point')->label('Maximum grade point')->state($this->point($scheme->max_grade_point)),
                    TextEntry::make('score_rounding')->label('Course scores rounded to')->state($this->rounding($scheme->score_precision, $scheme->score_rounding)),
                    TextEntry::make('gpa_rounding')->label('GPA and CGPA rounded to')->state($this->rounding($scheme->result_decimals, $scheme->result_rounding)),
                ]),
                Grid::make(['default' => 1, 'xl' => 2])->schema([
                    RepeatableEntry::make('bands')
                        ->label('Grades')
                        ->state($scheme->bands->sortByDesc('position')->map(fn (GradingSchemeBand $band): array => [
                            'grade' => $band->label,
                            'result' => $band->is_pass ? 'Pass' : 'Fail',
                            'scores' => $this->mark($band->min_score).' – '.$this->mark($band->max_score),
                            'point' => $this->point($band->grade_point),
                            'remark' => $band->remark ?? '—',
                        ])->values()->all())
                        ->table([
                            TableColumn::make('Grade'),
                            TableColumn::make('Result'),
                            TableColumn::make('Scores'),
                            TableColumn::make('Grade point'),
                            TableColumn::make('Remark'),
                        ])
                        ->schema([
                            TextEntry::make('grade')->weight('bold'),
                            TextEntry::make('result')
                                ->badge()
                                ->color(fn (string $state): string => $state === 'Pass' ? 'success' : 'danger'),
                            TextEntry::make('scores'),
                            TextEntry::make('point')->weight('semibold'),
                            TextEntry::make('remark')->color('gray'),
                        ]),
                    RepeatableEntry::make('classes')
                        ->label('Classes')
                        ->state($scheme->classificationBands->sortByDesc(fn (ClassificationBand $class): string => $class->kind.str_pad((string) Scaled::parse((string) $class->min_cgpa, Scaled::POINT), 6, '0', STR_PAD_LEFT))->map(fn (ClassificationBand $class): array => [
                            'class' => $class->label,
                            'cgpa' => $this->point($class->min_cgpa).' – '.$this->point($class->max_cgpa),
                            'kind' => ucfirst(ClassificationBand::KINDS[$class->kind] ?? $class->kind),
                        ])->values()->all())
                        ->placeholder('No classes')
                        ->table([
                            TableColumn::make('Class'),
                            TableColumn::make('CGPA'),
                            TableColumn::make('Kind'),
                        ])
                        ->schema([
                            TextEntry::make('class')->weight('semibold'),
                            TextEntry::make('cgpa'),
                            TextEntry::make('kind')->color('gray'),
                        ]),
                ]),
            ]))->all();
    }

    /**
     * @param  Collection<int, PromotionRuleSet>  $ruleSets
     * @return array<int, Component>
     */
    protected function ruleSets(Collection $ruleSets): array
    {
        if ($ruleSets->isEmpty()) {
            return [$this->emptyState('No promotion rules yet', 'The Admin sets them up under Promotion rules.', Heroicon::OutlinedArrowUpCircle)];
        }

        return [
            Callout::make('How the rules are used')
                ->description('At the end of each academic year the rules are tried from the top. The first rule whose conditions all hold decides the student\'s outcome; the last rule is for everyone else. On the final level of their path only Promote graduates a student.')
                ->info(),
            ...$ruleSets->map(fn (PromotionRuleSet $set): Section => Section::make($set->name)
                ->icon(Heroicon::OutlinedArrowUpCircle)
                ->description($this->confirmation($set))
                ->afterHeader([$this->confirmedBadge($set)])
                ->collapsible()
                ->schema([
                    RepeatableEntry::make('rules')
                        ->hiddenLabel()
                        ->state($set->rules->map(fn (PromotionRule $rule): array => [
                            'step' => (string) $rule->position,
                            'outcome' => $rule->outcome,
                            'goes_to' => PromotionRule::LEVEL_MOVEMENTS[$rule->level_movement] ?? $rule->level_movement,
                            'status' => $rule->sets_academic_status ? 'Marked '.$rule->sets_academic_status : 'Unchanged',
                            'conditions' => $rule->criteria->isEmpty() ? ['Everyone else'] : $rule->criteria->map(fn (PromotionRuleCriterion $criterion): string => $criterion->describe())->all(),
                        ])->all())
                        ->table([
                            TableColumn::make('#'),
                            TableColumn::make('Outcome'),
                            TableColumn::make('When'),
                            TableColumn::make('Student goes to'),
                            TableColumn::make('Status'),
                        ])
                        ->schema([
                            TextEntry::make('step')->weight('semibold'),
                            TextEntry::make('outcome')
                                ->badge()
                                ->formatStateUsing(fn (string $state): string => PromotionRule::OUTCOMES[$state] ?? $state)
                                ->color(fn (string $state): string => match ($state) {
                                    'promote' => 'success',
                                    'probation' => 'warning',
                                    'withdraw' => 'danger',
                                    default => 'info',
                                }),
                            TextEntry::make('conditions')->bulleted(),
                            TextEntry::make('goes_to'),
                            TextEntry::make('status')->color('gray'),
                        ]),
                ]))->all(),
        ];
    }

    /**
     * @param  Collection<int, CourseEquivalenceGroup>  $groups
     * @return array<int, Component>
     */
    protected function equivalences(Collection $groups): array
    {
        if ($groups->isEmpty()) {
            return [$this->emptyState('No course equivalences yet', 'The Admin sets them up under Course equivalences.', Heroicon::OutlinedLink)];
        }

        return [
            Callout::make('What equivalent courses mean')
                ->description('Courses in one group count as the same course: a student who takes one after another has repeated it, and which attempt counts follows the result policy.')
                ->info(),
            ...$groups->map(fn (CourseEquivalenceGroup $group): Section => Section::make($group->name)
                ->icon(Heroicon::OutlinedLink)
                ->description($group->reason)
                ->afterHeader([$this->badge(Department::PROGRAMME_TYPES[$group->programme_type] ?? $group->programme_type, $group->programme_type === 'degree' ? 'info' : 'warning')])
                ->collapsible()
                ->schema([
                    TextEntry::make('courses')
                        ->hiddenLabel()
                        ->state($group->courses->map(fn (Course $course): string => "{$course->code} — ".($course->department?->name ?? 'faculty elective'))->all())
                        ->badge()
                        ->color('gray'),
                ]))->all(),
        ];
    }

    /**
     * @return array<int, Component>
     */
    protected function workflow(SchoolResultSetting $settings): array
    {
        $roleColor = fn (string $state): string => $state === UserRole::Admin->value ? 'primary' : 'info';

        return [
            Section::make('Who can finalize and reopen results')
                ->icon(Heroicon::OutlinedLockClosed)
                ->description('Compiling, submitting and approving are open to both the Admin and the Exam Officer.')
                ->columns(2)
                ->schema([
                    TextEntry::make('finalize')->label('Finalize results')->state($settings->finalize_roles)->badge()->color($roleColor),
                    TextEntry::make('reopen')->label('Reopen finalized results')->state($settings->reopen_roles)->badge()->color($roleColor),
                ]),
            Section::make('Checks')
                ->icon(Heroicon::OutlinedShieldCheck)
                ->columns(2)
                ->schema([
                    IconEntry::make('warn_same_person')
                        ->label('Warn when the same person does two steps in a row')
                        ->state($settings->warn_same_person)
                        ->boolean(),
                    IconEntry::make('self_approval')
                        ->label('One person may approve their own fail-to-pass adjustment')
                        ->state($settings->allow_self_approved_fail_to_pass)
                        ->boolean(),
                ]),
        ];
    }

    protected function emptyState(string $heading, string $description, Heroicon $icon): EmptyState
    {
        return EmptyState::make($heading)->description($description)->icon($icon);
    }

    protected function badge(string $label, string $color): Text
    {
        return Text::make($label)->badge()->color($color);
    }

    protected function confirmedBadge(GradingScheme|PromotionRuleSet $model): Text
    {
        return $this->badge($model->isConfirmed() ? 'Confirmed' : 'Not confirmed', $model->isConfirmed() ? 'success' : 'warning');
    }

    protected function confirmation(GradingScheme|PromotionRuleSet $model): string
    {
        $locked = $model->isLocked() ? ' Results have been worked out with it, so it can no longer change.' : '';

        return $model->isConfirmed()
            ? 'Confirmed by '.($model->confirmer?->name ?? 'a former user').' on '.$model->confirmed_at->format('j M Y').'.'.$locked
            : 'Not confirmed yet: no policy can be activated with it.'.$locked;
    }

    /**
     * A mark as the school writes it: "70", "39.5".
     */
    protected function mark(mixed $value): string
    {
        $scaled = Scaled::parse((string) $value, 2);

        return Scaled::format($scaled, 2, Scaled::hasAtMostDecimals($scaled, 2, 0) ? 0 : (Scaled::hasAtMostDecimals($scaled, 2, 1) ? 1 : 2));
    }

    /**
     * A grade point or CGPA, always with 2 decimals: "4.50".
     */
    protected function point(mixed $value): string
    {
        return Scaled::format(Scaled::parse((string) $value, 2), 2);
    }

    protected function rounding(int $decimals, string $mode): string
    {
        $places = match ($decimals) {
            0 => 'Whole numbers',
            1 => '1 decimal place',
            default => "{$decimals} decimal places",
        };

        return $places.' ('.str_replace('_', ' ', $mode).')';
    }
}
