<?php

namespace App\Filament\Resources\Faculties\Pages;

use App\Actions\GenerateSpreadsheetTemplateXlsx;
use App\Filament\Resources\Concerns\ImportsSpreadsheetRows;
use App\Filament\Resources\Faculties\FacultyResource;
use App\Models\Faculty;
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

class BulkCreateFaculties extends Page
{
    use ImportsSpreadsheetRows;

    protected static string $resource = FacultyResource::class;

    protected string $view = 'filament.resources.faculties.pages.bulk-create-faculties';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<int, string> */
    public array $created = [];

    /** @var array<int, string> */
    public array $failed = [];

    public bool $hasProcessed = false;

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('create', Faculty::class) ?? false;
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
                    ->label('Faculties')
                    ->schema([
                        TextInput::make('name')
                            ->label('Faculty name')
                            ->required()
                            ->maxLength(255),
                        Select::make('programme_type')
                            ->label('Programme')
                            ->options(Faculty::PROGRAMME_TYPES)
                            ->required(),
                    ])
                    ->addActionLabel('Add another faculty')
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
                    $path = app(GenerateSpreadsheetTemplateXlsx::class)->handle('Faculties', ['Name', 'Programme'], [
                        'How to fill in the Faculties sheet',
                        'One faculty per row, starting on row 2. Do not change the column headings.',
                        'Name: required. Must not already exist for this school and programme.',
                        'Programme: required. Either "Degree" or "Diploma" (not case-sensitive).',
                    ]);

                    return response()->streamDownload(
                        function () use ($path): void {
                            readfile($path);
                            @unlink($path);
                        },
                        'faculties-template.xlsx',
                        ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
                    );
                }),
            Action::make('import')
                ->label('Import from file')
                ->schema([
                    FileUpload::make('file')
                        ->label('CSV or Excel file')
                        ->helperText('Columns: name, programme (degree/diploma)')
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

                    $this->createFaculties(array_map(
                        fn (array $row): array => [
                            'name' => $row['name'] ?? '',
                            'programme_type' => Str::lower(trim((string) ($row['programme'] ?? ''))),
                        ],
                        $rows,
                    ));
                }),
            Action::make('process')
                ->label('Create faculties')
                ->action('process'),
        ];
    }

    public function process(): void
    {
        $rows = $this->form->getState()['rows'] ?? [];

        $this->createFaculties($rows);

        $this->form->fill();
    }

    /**
     * @param  array<int, array{name?: string, programme_type?: string}>  $rows
     */
    protected function createFaculties(array $rows): void
    {
        $schoolId = auth()->user()->school_id;

        $created = [];
        $failed = [];
        $seenKeys = [];

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 1;
            $name = trim((string) ($row['name'] ?? ''));
            $programmeType = Str::lower(trim((string) ($row['programme_type'] ?? '')));

            if ($name === '' || $programmeType === '') {
                $failed[] = "Row {$rowNumber}: name and programme are required.";

                continue;
            }

            if (! array_key_exists($programmeType, Faculty::PROGRAMME_TYPES)) {
                $failed[] = "Row {$rowNumber} ({$name}): programme must be Degree or Diploma.";

                continue;
            }

            $key = Str::lower($name).'|'.$programmeType;

            if (in_array($key, $seenKeys, true)) {
                $failed[] = "Row {$rowNumber} ({$name}): duplicate in this list.";

                continue;
            }

            if (Faculty::query()->where('school_id', $schoolId)->whereRaw('LOWER(name) = ?', [Str::lower($name)])->where('programme_type', $programmeType)->exists()) {
                $failed[] = "Row {$rowNumber} ({$name}): already exists for this programme.";

                continue;
            }

            try {
                Faculty::create([
                    'school_id' => $schoolId,
                    'name' => $name,
                    'programme_type' => $programmeType,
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
            ->title(count($created).' faculty(ies) created, '.count($failed).' failed.');

        $failed === [] ? $notification->success() : $notification->warning();

        $notification->send();
    }
}
