<?php

namespace App\Filament\Resources\Students\Pages;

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
                            ->options(fn () => Department::query()->where('school_id', $schoolId)->pluck('name', 'id'))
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
            Action::make('import')
                ->label('Import from file')
                ->schema([
                    FileUpload::make('file')
                        ->label('CSV or Excel file')
                        ->helperText('Columns: name, email, password, matric_number, department, level (optional)')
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

                    $this->createStudents(array_map(fn (array $row): array => [
                        'department_id' => $departmentsByName[Str::lower(trim((string) ($row['department'] ?? '')))] ?? null,
                        'matric_number' => $row['matric_number'] ?? '',
                        'name' => $row['name'] ?? '',
                        'email' => $row['email'] ?? '',
                        'password' => $row['password'] ?? '',
                        'level' => $row['level'] ?? null,
                    ], $rows));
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
        $schoolId = auth()->user()->school_id;
        $departmentIds = Department::query()->where('school_id', $schoolId)->pluck('id')->all();
        $levelOptions = Level::optionsForSchool($schoolId);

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

            $matricKey = $departmentId.'|'.$matricNumber;

            if (in_array($email, $seenEmails, true) || in_array($matricKey, $seenMatricNumbers, true)) {
                $failed[] = "Row {$rowNumber} ({$email}): duplicate in this list.";

                continue;
            }

            if (
                Student::query()->where('email', $email)->exists()
                || Student::query()
                    ->where('school_id', $schoolId)
                    ->where('department_id', $departmentId)
                    ->where('matric_number', $matricNumber)
                    ->exists()
            ) {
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

            $seenEmails[] = $email;
            $seenMatricNumbers[] = $matricKey;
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
