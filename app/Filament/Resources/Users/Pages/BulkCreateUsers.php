<?php

namespace App\Filament\Resources\Users\Pages;

use App\Actions\GenerateSpreadsheetTemplateXlsx;
use App\Filament\Resources\Concerns\ImportsSpreadsheetRows;
use App\Filament\Resources\Users\UserResource;
use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class BulkCreateUsers extends Page
{
    use ImportsSpreadsheetRows;

    protected static string $resource = UserResource::class;

    protected string $view = 'filament.resources.users.pages.bulk-create-users';

    private const ASSIGNABLE_ROLES = ['HOD', 'Lecturer', 'Exam Officer'];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<int, string> */
    public array $created = [];

    /** @var array<int, string> */
    public array $failed = [];

    public bool $hasProcessed = false;

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('create', User::class) ?? false;
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        $schoolId = auth()->user()->school_id;

        return $schema
            ->components([
                Repeater::make('rows')
                    ->label('Users')
                    ->schema([
                        Select::make('department_id')
                            ->label('Department')
                            ->options(fn () => Department::query()->where('school_id', $schoolId)->get()
                                ->mapWithKeys(fn (Department $department): array => [$department->id => $department->labelWithProgramme()]))
                            ->required(),
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('email')
                            ->label('Email address')
                            ->email()
                            ->required()
                            ->maxLength(255),
                        TextInput::make('password')
                            ->password()
                            ->revealable()
                            ->required(),
                        TextInput::make('staff_id')
                            ->maxLength(255),
                        Select::make('gender')
                            ->options([
                                'male' => 'Male',
                                'female' => 'Female',
                            ]),
                        Select::make('roles')
                            ->label('Role')
                            ->options(fn () => Role::query()->whereIn('name', self::ASSIGNABLE_ROLES)->pluck('name', 'id'))
                            ->multiple()
                            ->required(),
                    ])
                    ->addActionLabel('Add another user')
                    ->defaultItems(1)
                    ->columns(2),
            ])
            ->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadTemplate')
                ->label('Download template')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(function () {
                    $path = app(GenerateSpreadsheetTemplateXlsx::class)->handle(
                        'Users',
                        ['Name', 'Email', 'Password', 'Department', 'Staff ID', 'Gender', 'Roles'],
                        [
                            'How to fill in the Users sheet',
                            'One staff member per row, starting on row 2. Do not change the column headings.',
                            'Name, Email, Password, Department and Roles are required.',
                            'Department: must match an existing department\'s name exactly (not case-sensitive).',
                            'Staff ID: optional.',
                            'Gender: optional, male or female.',
                            'Roles: one or more of HOD, Lecturer, Exam Officer, separated by "|" (for example: Lecturer|HOD).',
                        ],
                    );

                    return response()->streamDownload(
                        function () use ($path): void {
                            readfile($path);
                            @unlink($path);
                        },
                        'users-template.xlsx',
                        ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
                    );
                }),
            Action::make('import')
                ->label('Import from file')
                ->schema([
                    FileUpload::make('file')
                        ->label('CSV or Excel file')
                        ->helperText('Columns: name, email, password, department, staff_id (optional), gender (optional), roles (HOD, Lecturer and/or Exam Officer, separated by "|")')
                        ->acceptedFileTypes([
                            'text/csv',
                            'text/plain',
                            'application/vnd.ms-excel',
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        ])
                        ->disk('local')
                        ->directory('bulk-imports')
                        ->visibility('private')
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $rows = $this->parseSpreadsheetRows($data['file']);

                    Storage::disk('local')->delete($data['file']);

                    $schoolId = auth()->user()->school_id;

                    $departmentsByName = Department::query()
                        ->where('school_id', $schoolId)
                        ->pluck('id', 'name')
                        ->mapWithKeys(fn ($id, $name) => [Str::lower($name) => $id]);

                    $roleIdsByName = Role::query()
                        ->whereIn('name', self::ASSIGNABLE_ROLES)
                        ->pluck('id', 'name')
                        ->mapWithKeys(fn ($id, $name) => [Str::lower($name) => $id]);

                    $this->createUsers(array_map(function (array $row) use ($departmentsByName, $roleIdsByName): array {
                        $roleNames = array_filter(array_map('trim', explode('|', (string) ($row['roles'] ?? ''))));

                        return [
                            'department_id' => $departmentsByName[Str::lower(trim((string) ($row['department'] ?? '')))] ?? null,
                            'name' => $row['name'] ?? '',
                            'email' => $row['email'] ?? '',
                            'password' => $row['password'] ?? '',
                            'staff_id' => $row['staff_id'] ?? null,
                            'gender' => $row['gender'] ?? null,
                            'roles' => collect($roleNames)
                                ->map(fn (string $roleName) => $roleIdsByName[Str::lower($roleName)] ?? null)
                                ->filter()
                                ->values()
                                ->all(),
                        ];
                    }, $rows));
                }),
            Action::make('process')
                ->label('Create users')
                ->action('process'),
        ];
    }

    public function process(): void
    {
        $rows = $this->form->getState()['rows'] ?? [];

        $this->createUsers($rows);

        $this->form->fill();
    }

    /**
     * @param  array<int, array{department_id?: int|string|null, name?: string, email?: string, password?: string, staff_id?: string|null, gender?: string|null, roles?: array<int, int|string>}>  $rows
     */
    protected function createUsers(array $rows): void
    {
        $schoolId = auth()->user()->school_id;
        $departmentIds = Department::query()->where('school_id', $schoolId)->pluck('id')->all();
        $assignableRoleIds = Role::query()->whereIn('name', self::ASSIGNABLE_ROLES)->pluck('id')->all();

        $created = [];
        $failed = [];
        $seenEmails = [];
        $seenStaffIds = [];

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 1;
            $name = trim((string) ($row['name'] ?? ''));
            $email = Str::lower(trim((string) ($row['email'] ?? '')));
            $staffId = trim((string) ($row['staff_id'] ?? '')) ?: null;
            $departmentId = $row['department_id'] ?? null;
            $password = (string) ($row['password'] ?? '');
            $roleIds = array_values(array_intersect($row['roles'] ?? [], $assignableRoleIds));
            $gender = Str::lower(trim((string) ($row['gender'] ?? ''))) ?: null;

            if ($name === '' || $email === '' || $password === '' || $departmentId === null || $roleIds === []) {
                $failed[] = "Row {$rowNumber}: department, name, email, password and at least one valid role are required.";

                continue;
            }

            if (! in_array((int) $departmentId, $departmentIds, true)) {
                $failed[] = "Row {$rowNumber} ({$email}): invalid department.";

                continue;
            }

            if ($gender !== null && ! in_array($gender, ['male', 'female'], true)) {
                $failed[] = "Row {$rowNumber} ({$email}): gender must be \"male\" or \"female\".";

                continue;
            }

            $staffIdKey = $staffId !== null ? Str::lower($staffId) : null;

            if (
                in_array($email, $seenEmails, true)
                || ($staffIdKey !== null && in_array($staffIdKey, $seenStaffIds, true))
            ) {
                $failed[] = "Row {$rowNumber} ({$email}): duplicate in this list.";

                continue;
            }

            if (
                User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()
                || ($staffId !== null && User::query()->whereRaw('LOWER(staff_id) = ?', [$staffIdKey])->exists())
            ) {
                $failed[] = "Row {$rowNumber} ({$email}): already exists.";

                continue;
            }

            try {
                $user = User::create([
                    'school_id' => $schoolId,
                    'department_id' => $departmentId,
                    'name' => $name,
                    'email' => $email,
                    'password' => $password,
                    'staff_id' => $staffId,
                    'gender' => $gender,
                    'is_active' => true,
                ]);

                $user->roles()->sync($roleIds);
            } catch (Throwable) {
                $failed[] = "Row {$rowNumber} ({$email}): could not be created.";

                continue;
            }

            $seenEmails[] = $email;

            if ($staffIdKey !== null) {
                $seenStaffIds[] = $staffIdKey;
            }

            $created[] = $email;
        }

        $this->created = $created;
        $this->failed = $failed;
        $this->hasProcessed = true;

        $notification = Notification::make()
            ->title(count($created).' user(s) created, '.count($failed).' failed.');

        $failed === [] ? $notification->success() : $notification->warning();

        $notification->send();
    }
}
