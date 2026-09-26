<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Actions\GenerateSpreadsheetTemplateXlsx;
use App\Filament\Resources\Concerns\ImportsSpreadsheetRows;
use App\Filament\Resources\Courses\CourseResource;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Level;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class BulkCreateCourses extends Page
{
    use ImportsSpreadsheetRows;

    protected static string $resource = CourseResource::class;

    protected string $view = 'filament.resources.courses.pages.bulk-create-courses';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<int, string> */
    public array $created = [];

    /** @var array<int, string> */
    public array $failed = [];

    public bool $hasProcessed = false;

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('create', Course::class) ?? false;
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
                    ->label('Courses')
                    ->schema([
                        Select::make('type')
                            ->label('Course type')
                            ->options([
                                Course::SCOPE_DEPARTMENT => 'Department course',
                                Course::SCOPE_FACULTY => 'Faculty elective',
                                Course::SCOPE_SCHOOL => 'School-wide elective',
                            ])
                            ->default(Course::SCOPE_DEPARTMENT)
                            ->required()
                            ->live(),
                        Select::make('department_id')
                            ->label('Department')
                            ->options(fn () => Department::query()->where('school_id', $schoolId)->get()
                                ->mapWithKeys(fn (Department $department): array => [$department->id => $department->labelWithProgramme()]))
                            ->visible(fn (Get $get): bool => $get('type') === Course::SCOPE_DEPARTMENT)
                            ->required(fn (Get $get): bool => $get('type') === Course::SCOPE_DEPARTMENT),
                        Select::make('faculty_id')
                            ->label('Faculty')
                            ->options(fn () => Faculty::query()->where('school_id', $schoolId)->pluck('name', 'id'))
                            ->visible(fn (Get $get): bool => $get('type') === Course::SCOPE_FACULTY)
                            ->required(fn (Get $get): bool => $get('type') === Course::SCOPE_FACULTY),
                        Select::make('level_code')
                            ->label('Level')
                            ->options(fn (): array => Level::optionsForSchool($schoolId))
                            ->required(),
                        Select::make('semester')
                            ->options(['first' => 'First semester', 'second' => 'Second semester'])
                            ->required(),
                        TextInput::make('code')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('title')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('credit_units')
                            ->numeric()->integer()->minValue(0)->maxValue(20)->default(0),
                        Toggle::make('is_elective')
                            ->label('Elective')
                            ->visible(fn (Get $get): bool => $get('type') === Course::SCOPE_DEPARTMENT),
                        Toggle::make('is_cbt')->label('Uses CBT'),
                    ])
                    ->addActionLabel('Add another course')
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
                        'Courses',
                        ['Type', 'Department', 'Programme', 'Faculty', 'Eligible Departments', 'Level', 'Semester', 'Code', 'Title', 'Credit Units', 'Is Elective', 'Is CBT'],
                        [
                            'How to fill in the Courses sheet',
                            'One course per row, starting on row 2. Do not change the column headings.',
                            'Type: department, faculty or school. Leave blank and it is worked out for you: department if Department is filled, faculty if Faculty is filled, otherwise school-wide.',
                            'Department: required for a department course. Must match an existing department\'s name exactly (not case-sensitive).',
                            'Programme: required if Department is filled. Either "Degree" or "Diploma" (not case-sensitive). Must match that department\'s own programme — some schools have a Degree and a Diploma department with the same name.',
                            'Faculty: required for a faculty elective. Must match an existing faculty\'s name exactly.',
                            'Eligible Departments: optional, only for a faculty or school-wide elective. Department names separated by ; or ,. Leave blank to open it to every department (every department of that faculty, for a faculty elective).',
                            'Level and Semester (first or second) are required. Code and Title are required.',
                            'Credit Units: optional whole number, 0 to 20. Leave blank for 0.',
                            'Is Elective: optional (true/false/yes/no). Only meaningful for a department course - a faculty or school-wide course is always an elective.',
                            'Is CBT: optional (true/false/yes/no).',
                        ],
                    );

                    return response()->streamDownload(
                        function () use ($path): void {
                            readfile($path);
                            @unlink($path);
                        },
                        'courses-template.xlsx',
                        ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
                    );
                }),
            Action::make('import')
                ->label('Import from file')
                ->schema([
                    FileUpload::make('file')
                        ->label('CSV or Excel file')
                        ->helperText('Columns: code, title, level, semester, department + programme (degree/diploma) for a department course, or type (faculty/school) + faculty + eligible_departments (optional, semicolon-separated) for an elective. Optional: credit_units, is_elective, is_cbt.')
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

                    $departmentsByNameAndProgramme = Department::query()->where('school_id', $schoolId)->get(['id', 'name', 'programme_type'])
                        ->mapWithKeys(fn (Department $department): array => [
                            Str::lower($department->name).'|'.Str::lower((string) $department->programme_type) => $department->id,
                        ]);
                    $facultiesByName = Faculty::query()->where('school_id', $schoolId)->pluck('id', 'name')
                        ->mapWithKeys(fn ($id, $name) => [Str::lower($name) => $id]);

                    $this->createCourses(array_map(function (array $row) use ($departmentsByNameAndProgramme, $facultiesByName): array {
                        $type = Str::lower(trim((string) ($row['type'] ?? '')));
                        $departmentName = Str::lower(trim((string) ($row['department'] ?? '')));
                        $departmentKey = $departmentName.'|'.Str::lower(trim((string) ($row['programme'] ?? '')));
                        $facultyName = Str::lower(trim((string) ($row['faculty'] ?? '')));

                        if ($type === '') {
                            $type = $departmentName !== '' ? Course::SCOPE_DEPARTMENT : ($facultyName !== '' ? Course::SCOPE_FACULTY : Course::SCOPE_SCHOOL);
                        }

                        return [
                            'type' => $type,
                            'department_id' => $departmentName !== '' ? ($departmentsByNameAndProgramme[$departmentKey] ?? null) : null,
                            'faculty_id' => $facultyName !== '' ? ($facultiesByName[$facultyName] ?? null) : null,
                            'eligible_departments' => trim((string) ($row['eligible_departments'] ?? '')),
                            'level_code' => $row['level'] ?? '',
                            'semester' => $row['semester'] ?? '',
                            'code' => $row['code'] ?? '',
                            'title' => $row['title'] ?? '',
                            'credit_units' => $row['credit_units'] ?? '0',
                            'is_elective' => $this->parseBoolean($row['is_elective'] ?? null),
                            'is_cbt' => $this->parseBoolean($row['is_cbt'] ?? null),
                        ];
                    }, $rows));
                }),
            Action::make('process')
                ->label('Create courses')
                ->action('process'),
        ];
    }

    public function process(): void
    {
        $rows = $this->form->getState()['rows'] ?? [];

        $this->createCourses($rows);

        $this->form->fill();
    }

    /**
     * @param  array<int, array{type?: string, department_id?: int|string|null, faculty_id?: int|string|null, eligible_departments?: string|null, level_code?: string, semester?: string, code?: string, title?: string, credit_units?: int|string|null, is_elective?: bool, is_cbt?: bool}>  $rows
     */
    protected function createCourses(array $rows): void
    {
        $schoolId = auth()->user()->school_id;
        $departmentIds = Department::query()->where('school_id', $schoolId)->pluck('id')->all();
        $facultyIds = Faculty::query()->where('school_id', $schoolId)->pluck('id')->all();
        $levelOptions = Level::optionsForSchool($schoolId);

        $created = [];
        $failed = [];
        $seenCodes = [];

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 1;
            $type = $row['type'] ?? Course::SCOPE_DEPARTMENT;
            $code = trim((string) ($row['code'] ?? ''));
            $title = trim((string) ($row['title'] ?? ''));
            $levelCode = $this->resolveLevelCode($row['level_code'] ?? null, $levelOptions);
            $semester = Str::lower(trim((string) ($row['semester'] ?? '')));
            $departmentId = $row['department_id'] ?? null;
            $facultyId = $row['faculty_id'] ?? null;

            if ($code === '' || $title === '' || $levelCode === null || $levelCode === false || ! in_array($semester, ['first', 'second'], true)) {
                $failed[] = "Row {$rowNumber}: code, title, a valid level and semester (first/second) are required.";

                continue;
            }

            if ($type === Course::SCOPE_DEPARTMENT && ! in_array((int) $departmentId, $departmentIds, true)) {
                $failed[] = "Row {$rowNumber} ({$code}): invalid or missing department.";

                continue;
            }

            if ($type === Course::SCOPE_FACULTY && ! in_array((int) $facultyId, $facultyIds, true)) {
                $failed[] = "Row {$rowNumber} ({$code}): invalid or missing faculty.";

                continue;
            }

            if (in_array(Str::lower($code), $seenCodes, true)) {
                $failed[] = "Row {$rowNumber} ({$code}): duplicate in this list.";

                continue;
            }

            if (Course::query()->where('school_id', $schoolId)->whereRaw('LOWER(code) = ?', [Str::lower($code)])->exists()) {
                $failed[] = "Row {$rowNumber} ({$code}): already exists.";

                continue;
            }

            try {
                DB::transaction(function () use ($type, $departmentId, $levelCode, $semester, $code, $title, $row, $schoolId): void {
                    $course = Course::create([
                        'school_id' => $schoolId,
                        'department_id' => $type === Course::SCOPE_DEPARTMENT ? $departmentId : null,
                        'faculty_id' => $type === Course::SCOPE_FACULTY ? $row['faculty_id'] : null,
                        'level_code' => $levelCode,
                        'semester' => $semester,
                        'code' => $code,
                        'title' => $title,
                        'credit_units' => (int) ($row['credit_units'] ?? 0),
                        'is_elective' => (bool) ($row['is_elective'] ?? false),
                        'is_cbt' => (bool) ($row['is_cbt'] ?? false),
                    ]);

                    $eligible = trim((string) ($row['eligible_departments'] ?? ''));

                    if ($type !== Course::SCOPE_DEPARTMENT && $eligible !== '') {
                        $names = collect(preg_split('/[;,]/', $eligible))->map(fn (string $name): string => trim($name))->filter();

                        $ids = Department::query()
                            ->where('school_id', $schoolId)
                            ->whereIn('name', $names)
                            ->pluck('id');

                        if ($ids->count() !== $names->count()) {
                            throw new DomainException('One or more eligible departments were not recognised.');
                        }

                        $course->setEligibleDepartments($ids->all());
                    }
                });
            } catch (DomainException $exception) {
                $failed[] = "Row {$rowNumber} ({$code}): {$exception->getMessage()}";

                continue;
            } catch (Throwable) {
                $failed[] = "Row {$rowNumber} ({$code}): could not be created.";

                continue;
            }

            $seenCodes[] = Str::lower($code);
            $created[] = "{$code} — {$title}";
        }

        $this->created = $created;
        $this->failed = $failed;
        $this->hasProcessed = true;

        $notification = Notification::make()
            ->title(count($created).' course(s) created, '.count($failed).' failed.');

        $failed === [] ? $notification->success() : $notification->warning();

        $notification->send();
    }

    /**
     * Matches a spreadsheet/form level value to one of the school's level
     * codes (by code or display name, ignoring case). null means blank; false
     * means the value is not one of the school's levels.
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

    protected function parseBoolean(mixed $value): bool
    {
        return in_array(Str::lower(trim((string) $value)), ['1', 'true', 'yes', 'y'], true);
    }
}
