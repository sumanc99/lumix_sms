<?php

namespace App\Filament\Resources\Students\Pages;

use App\Actions\GenerateSpreadsheetTemplateXlsx;
use App\Filament\Resources\Concerns\ImportsSpreadsheetRows;
use App\Filament\Resources\Students\StudentResource;
use App\Models\Department;
use App\Models\Level;
use App\Models\Student;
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

class BulkCreateStudents extends Page
{
    use ImportsSpreadsheetRows;

    protected static string $resource = StudentResource::class;

    protected string $view = 'filament.resources.students.pages.bulk-create-students';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<int, string> */
    public array $created = [];

    /** @var array<int, string> */
    public array $failed = [];

    public bool $hasProcessed = false;

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('create', Student::class) ?? false;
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
                    ->label('Students')
                    ->schema([
                        Select::make('department_id')
                            ->label('Department')
                            ->options(fn () => Department::query()->where('school_id', $schoolId)->get()
                                ->mapWithKeys(fn (Department $department): array => [$department->id => $department->labelWithProgramme()]))
                            ->required(),
                        TextInput::make('matric_number')
                            ->required()
                            ->maxLength(255),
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
                        Select::make('level')
                            ->options(fn (): array => Level::optionsForSchool(auth()->user()->school_id)),
                    ])
                    ->addActionLabel('Add another student')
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
                        'Students',
                        ['Name', 'Email', 'Password', 'Matric Number', 'Department', 'Programme', 'Level'],
                        [
                            'How to fill in the Students sheet',
                            'One student per row, starting on row 2. Do not change the column headings.',
                            'Name, Email, Password, Matric Number, Department and Programme are required.',
                            'Department: must match an existing department\'s name exactly (not case-sensitive).',
                            'Programme: either "Degree" or "Diploma" (not case-sensitive). Must match the named department\'s own programme — some schools have a Degree and a Diploma department with the same name.',
                            'Level: optional. Match an existing level\'s code or name (e.g. 100L). Leave blank for no level.',
                            'Matric numbers only need to be unique within their own department, not across the whole school.',
                        ],
                    );

                    return response()->streamDownload(
                        function () use ($path): void {
                            readfile($path);
                            @unlink($path);
                        },
                        'students-template.xlsx',
                        ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
                    );
                }),
            Action::make('import')
                ->label('Import from file')
                ->schema([
                    FileUpload::make('file')
                        ->label('CSV or Excel file')
                        ->helperText('Columns: name, email, password, matric_number, department, programme (degree/diploma), level (optional)')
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

                    $departmentsByNameAndProgramme = Department::query()
                        ->where('school_id', $schoolId)
                        ->get(['id', 'name', 'programme_type'])
                        ->mapWithKeys(fn (Department $department): array => [
                            Str::lower($department->name).'|'.Str::lower((string) $department->programme_type) => $department->id,
                        ]);

                    $this->createStudents(array_map(function (array $row) use ($departmentsByNameAndProgramme): array {
                        $departmentKey = Str::lower(trim((string) ($row['department'] ?? ''))).'|'.Str::lower(trim((string) ($row['programme'] ?? '')));

                        return [
                            'department_id' => $departmentsByNameAndProgramme[$departmentKey] ?? null,
                            'matric_number' => $row['matric_number'] ?? '',
                            'name' => $row['name'] ?? '',
                            'email' => $row['email'] ?? '',
                            'password' => $row['password'] ?? '',
                            'level' => $row['level'] ?? null,
                        ];
                    }, $rows));
                }),
            Action::make('process')
                ->label('Create students')
                ->action('process'),
        ];
    }

    public function process(): void
    {
        $rows = $this->form->getState()['rows'] ?? [];

        $this->createStudents($rows);

        $this->form->fill();
    }

    /**
     * @param  array<int, array{department_id?: int|string|null, matric_number?: string, name?: string, email?: string, password?: string, level?: string|null}>  $rows
     */
    protected function createStudents(array $rows): void
    {
        // hashing each row's password (bcrypt) is the dominant cost for a
        // large import - this keeps a few hundred rows from hitting PHP's
        // default 30s request limit; 0 = no limit, since the row count (and
        // this server's hashing speed) can vary widely
        set_time_limit(0);

        $schoolId = auth()->user()->school_id;
        $departmentIds = Department::query()->where('school_id', $schoolId)->pluck('id')->all();
        $levelOptions = Level::optionsForSchool($schoolId);

        // one query each instead of two per row, so a large import doesn't
        // also multiply its database round-trips by the row count
        $existingEmails = Student::query()->pluck('email')->map(fn (string $email): string => Str::lower($email))->flip();
        $existingMatricKeys = Student::query()
            ->where('school_id', $schoolId)
            ->get(['department_id', 'matric_number'])
            ->map(fn (Student $student): string => $student->department_id.'|'.Str::lower($student->matric_number))
            ->flip();

        $created = [];
        $failed = [];
        $seenEmails = [];
        $seenMatricNumbers = []; // keyed by department, since matric numbers are only unique within one

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 1;
            $name = trim((string) ($row['name'] ?? ''));
            $email = Str::lower(trim((string) ($row['email'] ?? '')));
            $matricNumber = trim((string) ($row['matric_number'] ?? ''));
            $departmentId = $row['department_id'] ?? null;
            $password = (string) ($row['password'] ?? '');
            $level = $this->resolveLevelCode($row['level'] ?? null, $levelOptions);

            if ($name === '' || $email === '' || $matricNumber === '' || $password === '' || $departmentId === null) {
                $failed[] = "Row {$rowNumber}: department, matric number, name, email and password are required.";

                continue;
            }

            if (! in_array((int) $departmentId, $departmentIds, true)) {
                $failed[] = "Row {$rowNumber} ({$email}): invalid department.";

                continue;
            }

            if ($level === false) {
                $failed[] = "Row {$rowNumber} ({$email}): unknown level.";

                continue;
            }

            $matricKey = $departmentId.'|'.Str::lower($matricNumber);

            if (isset($seenEmails[$email]) || isset($seenMatricNumbers[$matricKey])) {
                $failed[] = "Row {$rowNumber} ({$email}): duplicate in this list.";

                continue;
            }

            if ($existingEmails->has($email) || $existingMatricKeys->has($matricKey)) {
                $failed[] = "Row {$rowNumber} ({$email}): already exists.";

                continue;
            }

            try {
                Student::create([
                    'school_id' => $schoolId,
                    'department_id' => $departmentId,
                    'matric_number' => $matricNumber,
                    'name' => $name,
                    'email' => $email,
                    'password' => $password,
                    'level' => $level,
                ]);
            } catch (Throwable) {
                $failed[] = "Row {$rowNumber} ({$email}): could not be created.";

                continue;
            }

            $seenEmails[$email] = true;
            $seenMatricNumbers[$matricKey] = true;
            $created[] = $email;
        }

        $this->created = $created;
        $this->failed = $failed;
        $this->hasProcessed = true;

        $notification = Notification::make()
            ->title(count($created).' student(s) created, '.count($failed).' failed.');

        $failed === [] ? $notification->success() : $notification->warning();

        $notification->send();
    }

    /**
     * Matches a spreadsheet/form level value to one of the school's level
     * codes (by code or display name, ignoring case). Blank means no level;
     * false means the value is not one of the school's levels.
     *
     * @param  array<string, string>  $levelOptions  level names keyed by code
     */
    protected function resolveLevelCode(mixed $value, array $levelOptions): string|false|null
    {
        $value = Str::lower(trim((string) $value));

        if ($value === '') {
            return null;
        }

        foreach ($levelOptions as $code => $name) {
            if ($value === Str::lower((string) $code) || $value === Str::lower($name)) {
                return (string) $code;
            }
        }

        return false;
    }
}
