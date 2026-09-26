<?php

namespace App\Filament\Resources\Departments\Pages;

use App\Actions\GenerateSpreadsheetTemplateXlsx;
use App\Filament\Resources\Concerns\ImportsSpreadsheetRows;
use App\Filament\Resources\Departments\DepartmentResource;
use App\Models\Department;
use App\Models\Faculty;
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

class BulkCreateDepartments extends Page
{
    use ImportsSpreadsheetRows;

    protected static string $resource = DepartmentResource::class;

    protected string $view = 'filament.resources.departments.pages.bulk-create-departments';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<int, string> */
    public array $created = [];

    /** @var array<int, string> */
    public array $failed = [];

    public bool $hasProcessed = false;

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('create', Department::class) ?? false;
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
                    ->label('Departments')
                    ->schema([
                        Select::make('faculty_id')
                            ->label('Faculty')
                            ->options(fn () => Faculty::query()->where('school_id', $schoolId)->pluck('name', 'id'))
                            ->required(),
                        Select::make('programme_type')
                            ->label('Programme')
                            ->options(Department::PROGRAMME_TYPES)
                            ->required(),
                        TextInput::make('name')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('code')
                            ->maxLength(255),
                        Select::make('hod_id')
                            ->label('Head of Department')
                            ->options(fn () => User::query()->where('school_id', $schoolId)->pluck('name', 'id')),
                    ])
                    ->addActionLabel('Add another department')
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
                    $path = app(GenerateSpreadsheetTemplateXlsx::class)->handle('Departments', ['Name', 'Code', 'Faculty', 'Programme', 'HOD Email'], [
                        'How to fill in the Departments sheet',
                        'One department per row, starting on row 2. Do not change the column headings.',
                        'Name: required.',
                        'Code: optional.',
                        'Faculty: required. Must match an existing faculty\'s name exactly (not case-sensitive).',
                        'Programme: required. Either "Degree" or "Diploma" (not case-sensitive).',
                        'HOD Email: optional. If given, must match an existing staff account\'s email.',
                    ]);

                    return response()->streamDownload(
                        function () use ($path): void {
                            readfile($path);
                            @unlink($path);
                        },
                        'departments-template.xlsx',
                        ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
                    );
                }),
            Action::make('import')
                ->label('Import from file')
                ->schema([
                    FileUpload::make('file')
                        ->label('CSV or Excel file')
                        ->helperText('Columns: name, code (optional), faculty, programme (degree/diploma), hod_email (optional)')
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

                    $facultiesByName = Faculty::query()
                        ->where('school_id', $schoolId)
                        ->pluck('id', 'name')
                        ->mapWithKeys(fn ($id, $name) => [Str::lower($name) => $id]);

                    $usersByEmail = User::query()
                        ->where('school_id', $schoolId)
                        ->pluck('id', 'email')
                        ->mapWithKeys(fn ($id, $email) => [Str::lower($email) => $id]);

                    $this->createDepartments(array_map(function (array $row) use ($facultiesByName, $usersByEmail): array {
                        $hodEmail = Str::lower(trim((string) ($row['hod_email'] ?? '')));

                        return [
                            'faculty_id' => $facultiesByName[Str::lower(trim((string) ($row['faculty'] ?? '')))] ?? null,
                            'programme_type' => Str::lower(trim((string) ($row['programme'] ?? ''))),
                            'name' => $row['name'] ?? '',
                            'code' => $row['code'] ?? null,
                            'hod_id' => $hodEmail !== '' ? ($usersByEmail[$hodEmail] ?? null) : null,
                        ];
                    }, $rows));
                }),
            Action::make('process')
                ->label('Create departments')
                ->action('process'),
        ];
    }

    public function process(): void
    {
        $rows = $this->form->getState()['rows'] ?? [];

        $this->createDepartments($rows);

        $this->form->fill();
    }

    /**
     * @param  array<int, array{faculty_id?: int|string|null, programme_type?: string|null, name?: string, code?: string|null, hod_id?: int|string|null}>  $rows
     */
    protected function createDepartments(array $rows): void
    {
        $schoolId = auth()->user()->school_id;
        $facultyIds = Faculty::query()->where('school_id', $schoolId)->pluck('id')->all();
        $userIds = User::query()->where('school_id', $schoolId)->pluck('id')->all();

        $created = [];
        $failed = [];
        $seenKeys = [];

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 1;
            $name = trim((string) ($row['name'] ?? ''));
            $facultyId = $row['faculty_id'] ?? null;
            $programmeType = Str::lower(trim((string) ($row['programme_type'] ?? '')));
            $hodId = $row['hod_id'] ?? null;

            if ($name === '' || $facultyId === null || $programmeType === '') {
                $failed[] = "Row {$rowNumber}: faculty, programme and name are required.";

                continue;
            }

            if (! in_array((int) $facultyId, $facultyIds, true)) {
                $failed[] = "Row {$rowNumber} ({$name}): invalid faculty.";

                continue;
            }

            if (! array_key_exists($programmeType, Department::PROGRAMME_TYPES)) {
                $failed[] = "Row {$rowNumber} ({$name}): programme must be Degree or Diploma.";

                continue;
            }

            if ($hodId !== null && ! in_array((int) $hodId, $userIds, true)) {
                $failed[] = "Row {$rowNumber} ({$name}): invalid head of department.";

                continue;
            }

            $key = Str::lower($name).'|'.$programmeType;

            if (in_array($key, $seenKeys, true)) {
                $failed[] = "Row {$rowNumber} ({$name}): duplicate in this list.";

                continue;
            }

            if (Department::query()->where('school_id', $schoolId)->whereRaw('LOWER(name) = ?', [Str::lower($name)])->where('programme_type', $programmeType)->exists()) {
                $failed[] = "Row {$rowNumber} ({$name}): already exists for this programme.";

                continue;
            }

            try {
                Department::create([
                    'school_id' => $schoolId,
                    'faculty_id' => $facultyId,
                    'programme_type' => $programmeType,
                    'name' => $name,
                    'code' => $row['code'] ?? null,
                    'hod_id' => $hodId,
                ]);
            } catch (Throwable) {
                $failed[] = "Row {$rowNumber} ({$name}): could not be created.";

                continue;
            }

            $seenKeys[] = $key;
            $created[] = $name;
        }

        $this->created = $created;
        $this->failed = $failed;
        $this->hasProcessed = true;

        $notification = Notification::make()
            ->title(count($created).' department(s) created, '.count($failed).' failed.');

        $failed === [] ? $notification->success() : $notification->warning();

        $notification->send();
    }
}
