<?php

namespace App\Filament\Resources\ResultPolicies\RelationManagers;

use App\Actions\Results\ActivateResultPolicyVersion;
use App\Actions\Results\DuplicateResultPolicyVersion;
use App\Actions\Results\SaveResultPolicyVersion;
use App\Models\AcademicSession;
use App\Models\GradingScheme;
use App\Models\PromotionRuleSet;
use App\Models\ResultPolicy;
use App\Models\ResultPolicyVersion;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use InvalidArgumentException;

/**
 * A policy's versions. Drafts are created, edited and activated here through
 * the result policy actions, which do every check; a version in force is
 * changed by duplicating it.
 */
class VersionsRelationManager extends RelationManager
{
    protected static string $relationship = 'versions';

    protected static ?string $title = 'Versions';

    public function table(Table $table): Table
    {
        $canManage = fn (): bool => auth()->user()->can('update', $this->getOwnerRecord());

        return $table
            ->description('A draft can be edited. Activating it for an academic year puts it in force from that year (both semesters and that year\'s promotion) until a later version\'s year; after that it can\'t be edited, and the grading scheme and promotion rules it uses can\'t change. To change a version in force, duplicate it, edit the draft, and activate that.')
            ->modifyQueryUsing(fn ($query) => $query->with(['gradingScheme', 'promotionRuleSet', 'activator']))
            ->columns([
                TextColumn::make('version_number')
                    ->label('Version')
                    ->formatStateUsing(fn (int $state): string => "v{$state}"),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ResultPolicyVersion::STATUSES[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        ResultPolicyVersion::ACTIVE => 'success',
                        ResultPolicyVersion::DRAFT => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('effective_from_academic_year')
                    ->label('In force from')
                    ->placeholder('—'),
                TextColumn::make('gradingScheme.name')
                    ->label('Grading scheme')
                    ->description(fn (ResultPolicyVersion $record): ?string => $record->gradingScheme->isConfirmed() ? null : 'Not confirmed'),
                TextColumn::make('promotionRuleSet.name')
                    ->label('Promotion rules')
                    ->description(fn (ResultPolicyVersion $record): ?string => $record->promotionRuleSet->isConfirmed() ? null : 'Not confirmed'),
                TextColumn::make('repeat_policy')
                    ->label('Repeated course counts')
                    ->formatStateUsing(fn (string $state): string => ResultPolicyVersion::REPEAT_POLICIES[$state] ?? $state),
                TextColumn::make('activated_at')
                    ->label('Activated')
                    ->dateTime('j M Y')
                    ->description(fn (ResultPolicyVersion $record): ?string => $record->activator?->name)
                    ->placeholder('—'),
            ])
            ->headerActions([
                Action::make('newDraft')
                    ->label('New draft')
                    ->visible($canManage)
                    ->schema(fn (): array => $this->fields())
                    ->action(fn (array $data) => $this->save(null, $data)),
            ])
            ->recordActions([
                Action::make('activate')
                    ->label('Activate')
                    ->icon(Heroicon::OutlinedPlay)
                    ->color('success')
                    ->visible(fn (ResultPolicyVersion $record): bool => $record->isDraft() && $canManage())
                    ->modalDescription('From this academic year on, results will be worked out with this version. Its grading scheme and promotion rules must be confirmed, and can no longer change afterwards. A version already active from the same year is retired.')
                    ->schema([
                        TextInput::make('academic_year')
                            ->label('In force from academic year')
                            ->placeholder('2026/2027')
                            ->datalist(fn (): array => AcademicSession::query()->where('school_id', $this->getOwnerRecord()->school_id)->whereNotNull('academic_year')->distinct()->orderByDesc('academic_year')->pluck('academic_year')->all())
                            ->default(fn (): ?string => AcademicSession::currentFor($this->getOwnerRecord()->school_id)?->academic_year)
                            ->required(),
                    ])
                    ->action(function (ResultPolicyVersion $record, array $data): void {
                        try {
                            app(ActivateResultPolicyVersion::class)->handle($record, $data['academic_year'], auth()->user());
                        } catch (DomainException $exception) {
                            Notification::make()->danger()->title('Not activated')->body($exception->getMessage())->persistent()->send();

                            return;
                        }

                        Notification::make()->success()->title("v{$record->version_number} is in force from {$data['academic_year']}")->send();
                    }),
                Action::make('edit')
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (ResultPolicyVersion $record): bool => $record->isDraft() && $canManage())
                    ->fillForm(fn (ResultPolicyVersion $record): array => $record->only(['grading_scheme_id', 'promotion_rule_set_id', 'repeat_policy', 'missing_score_policy', 'max_moderation_delta', 'failed_electives_outstanding']))
                    ->schema(fn (): array => $this->fields())
                    ->action(fn (ResultPolicyVersion $record, array $data) => $this->save($record, $data)),
                Action::make('duplicate')
                    ->label('Duplicate as draft')
                    ->icon(Heroicon::OutlinedDocumentDuplicate)
                    ->color('gray')
                    ->visible($canManage)
                    ->action(function (ResultPolicyVersion $record): void {
                        $copy = app(DuplicateResultPolicyVersion::class)->handle($record, auth()->user());
                        Notification::make()->success()->title("v{$copy->version_number} created as a draft")->send();
                    }),
                DeleteAction::make()
                    ->visible(fn (ResultPolicyVersion $record): bool => $record->isDraft() && $canManage()),
            ]);
    }

    /**
     * @return array<int, mixed>
     */
    protected function fields(): array
    {
        $schoolId = $this->getOwnerRecord()->school_id;
        $label = fn (string $name, bool $confirmed): string => $confirmed ? $name : "{$name} (not confirmed)";

        return [
            Select::make('grading_scheme_id')
                ->label('Grading scheme')
                ->options(fn (): array => GradingScheme::query()->where('school_id', $schoolId)->orderBy('name')->get()->mapWithKeys(fn (GradingScheme $scheme): array => [$scheme->id => $label($scheme->name, $scheme->isConfirmed())])->all())
                ->required(),
            Select::make('promotion_rule_set_id')
                ->label('Promotion rules')
                ->options(fn (): array => PromotionRuleSet::query()->where('school_id', $schoolId)->orderBy('name')->get()->mapWithKeys(fn (PromotionRuleSet $set): array => [$set->id => $label($set->name, $set->isConfirmed())])->all())
                ->required(),
            Select::make('repeat_policy')
                ->label('When a course is taken more than once, what counts')
                ->options(ResultPolicyVersion::REPEAT_POLICIES)
                ->default('latest')
                ->required(),
            Select::make('missing_score_policy')
                ->label('A missing mark means')
                ->options(ResultPolicyVersion::MISSING_SCORE_POLICIES)
                ->default('incomplete')
                ->required(),
            TextInput::make('max_moderation_delta')
                ->label('Largest moderation allowed')
                ->numeric()
                ->minValue(0)
                ->maxValue(100)
                ->default(0)
                ->suffix('marks')
                ->helperText('How far a moderation may raise or lower a course score. 0 means no moderation.'),
            Toggle::make('failed_electives_outstanding')
                ->label('A failed elective stays outstanding until passed')
                ->default(true),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function save(?ResultPolicyVersion $version, array $data): void
    {
        /** @var ResultPolicy $policy */
        $policy = $this->getOwnerRecord();

        try {
            $saved = app(SaveResultPolicyVersion::class)->handle($policy, $version, $data, auth()->user());
        } catch (InvalidArgumentException|DomainException $exception) {
            Notification::make()->danger()->title('Not saved')->body($exception->getMessage())->persistent()->send();

            return;
        }

        Notification::make()->success()->title("v{$saved->version_number} saved as a draft")->send();
    }
}
