<?php

namespace App\Filament\Resources\Users\Pages;

use App\Actions\GenerateSpreadsheetTemplateXlsx;
use App\Filament\Resources\Concerns\ImportsSpreadsheetRows;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Models\UserRole;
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
        return $schema
            ->components([
                Repeater::make('rows')
                    ->label('Users')
                    ->schema([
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
                        ['Name', 'Email', 'Password', 'Staff ID', 'Gender'],
                        [
                            'How to fill in the Users sheet',
                            'One staff member per row, starting on row 2. Do not change the column headings.',
                            'Name, Email and Password are required.',
                            'Staff ID: optional.',
                            'Gender: optional, male or female.',
                            'Every staff member created here is an Exam Officer - the only staff role.',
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
                        ->helperText('Columns: name, email, password, staff_id (optional), gender (optional)')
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

                    $this->createUsers(array_map(fn (array $row): array => [
                        'name' => $row['name'] ?? '',
                        'email' => $row['email'] ?? '',
                        'password' => $row['password'] ?? '',
                        'staff_id' => $row['staff_id'] ?? null,
                        'gender' => $row['gender'] ?? null,
                    ], $rows));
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
     * @param  array<int, array{name?: string, email?: string, password?: string, staff_id?: string|null, gender?: string|null}>  $rows
     */
    protected function createUsers(array $rows): void
    {
        // hashing each row's password (bcrypt) is the dominant cost for a
        // large import - this keeps a few hundred rows from hitting PHP's
        // default 30s request limit; 0 = no limit, since the row count (and
        // this server's hashing speed) can vary widely
        set_time_limit(0);

        $schoolId = auth()->user()->school_id;

        // one query each instead of two per row, so a large import doesn't
        // also multiply its database round-trips by the row count
        $existingEmails = User::query()->pluck('email')->map(fn (string $email): string => Str::lower($email))->flip();
        $existingStaffIds = User::query()->whereNotNull('staff_id')->pluck('staff_id')->map(fn (string $id): string => Str::lower($id))->flip();

        $created = [];
        $failed = [];
        $seenEmails = [];
        $seenStaffIds = [];

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 1;
            $name = trim((string) ($row['name'] ?? ''));
            $email = Str::lower(trim((string) ($row['email'] ?? '')));
            $staffId = trim((string) ($row['staff_id'] ?? '')) ?: null;
            $password = (string) ($row['password'] ?? '');
            $gender = Str::lower(trim((string) ($row['gender'] ?? ''))) ?: null;

            if ($name === '' || $email === '' || $password === '') {
                $failed[] = "Row {$rowNumber}: name, email and password are required.";

                continue;
            }

            if ($gender !== null && ! in_array($gender, ['male', 'female'], true)) {
                $failed[] = "Row {$rowNumber} ({$email}): gender must be \"male\" or \"female\".";

                continue;
            }

            $staffIdKey = $staffId !== null ? Str::lower($staffId) : null;

            if (
                isset($seenEmails[$email])
                || ($staffIdKey !== null && isset($seenStaffIds[$staffIdKey]))
            ) {
                $failed[] = "Row {$rowNumber} ({$email}): duplicate in this list.";

                continue;
            }

            if (
                $existingEmails->has($email)
                || ($staffIdKey !== null && $existingStaffIds->has($staffIdKey))
            ) {
                $failed[] = "Row {$rowNumber} ({$email}): already exists.";

                continue;
            }

            try {
                User::create([
                    'school_id' => $schoolId,
                    'name' => $name,
                    'email' => $email,
                    'password' => $password,
                    'staff_id' => $staffId,
                    'gender' => $gender,
                    'role' => UserRole::ExamOfficer,
                    'is_active' => true,
                ]);
            } catch (Throwable) {
                $failed[] = "Row {$rowNumber} ({$email}): could not be created.";

                continue;
            }

            $seenEmails[$email] = true;

            if ($staffIdKey !== null) {
                $seenStaffIds[$staffIdKey] = true;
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
