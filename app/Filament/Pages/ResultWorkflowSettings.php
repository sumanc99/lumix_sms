<?php

namespace App\Filament\Pages;

use App\Actions\Results\UpdateSchoolResultSettings;
use App\Models\SchoolResultSetting;
use App\Models\SchoolResultSettingChange;
use App\Models\UserRole;
use BackedEnum;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use UnitEnum;

/**
 * The Admin's results workflow settings for their school, and the record
 * of every change made to them.
 */
class ResultWorkflowSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Result workflow';

    protected static ?string $title = 'Result workflow';

    protected string $view = 'filament.pages.result-workflow-settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    public function mount(): void
    {
        $settings = SchoolResultSetting::forSchool(auth()->user()->school_id);

        $this->form->fill([
            'officer_finalizes' => in_array(UserRole::ExamOfficer->value, $settings->finalize_roles, true),
            'officer_reopens' => in_array(UserRole::ExamOfficer->value, $settings->reopen_roles, true),
            'warn_same_person' => $settings->warn_same_person,
            'allow_self_approved_fail_to_pass' => $settings->allow_self_approved_fail_to_pass,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Who can finalize and reopen results')
                    ->description('The Admin always can. Compiling, submitting and approving results are open to the Admin and the Exam Officer either way.')
                    ->schema([
                        Toggle::make('officer_finalizes')
                            ->label('The Exam Officer can finalize results'),
                        Toggle::make('officer_reopens')
                            ->label('The Exam Officer can reopen finalized results'),
                    ]),
                Section::make('Checks')
                    ->schema([
                        Toggle::make('warn_same_person')
                            ->label('Warn when the same person does two steps in a row')
                            ->helperText('E.g. compiling and then approving the same results. It is only a warning; they can go on.'),
                        Toggle::make('allow_self_approved_fail_to_pass')
                            ->label('Let one person approve their own fail-to-pass adjustment')
                            ->helperText('Normally an adjustment that turns a fail into a pass needs a second person to approve it. Turn this on if the school has only one person to do it: they then have to give a reason and confirm, and those adjustments are listed separately.'),
                    ]),
            ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $roles = fn (bool $officer): array => array_filter([UserRole::Admin->value, $officer ? UserRole::ExamOfficer->value : null]);

        try {
            app(UpdateSchoolResultSettings::class)->handle(auth()->user()->school_id, [
                'finalize_roles' => $roles((bool) $state['officer_finalizes']),
                'reopen_roles' => $roles((bool) $state['officer_reopens']),
                'warn_same_person' => (bool) $state['warn_same_person'],
                'allow_self_approved_fail_to_pass' => (bool) $state['allow_self_approved_fail_to_pass'],
            ], auth()->user());
        } catch (InvalidArgumentException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()->title('Result workflow saved')->send();
    }

    /**
     * @return Collection<int, SchoolResultSettingChange>
     */
    public function getChanges(): Collection
    {
        return SchoolResultSettingChange::query()
            ->where('school_id', auth()->user()->school_id)
            ->latest('changed_at')
            ->latest('id')
            ->limit(20)
            ->get();
    }

    public static function describe(string $setting, mixed $value): string
    {
        return match ($setting) {
            'finalize_roles', 'reopen_roles' => implode(' and ', (array) $value) ?: 'nobody',
            default => $value ? 'On' : 'Off',
        };
    }

    public static function settingLabel(string $setting): string
    {
        return match ($setting) {
            'finalize_roles' => 'Who can finalize',
            'reopen_roles' => 'Who can reopen',
            'warn_same_person' => 'Same-person warning',
            'allow_self_approved_fail_to_pass' => 'Self-approved fail-to-pass',
            default => $setting,
        };
    }
}
