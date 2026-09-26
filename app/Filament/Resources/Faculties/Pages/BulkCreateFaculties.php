<?php

namespace App\Filament\Resources\Faculties\Pages;

use App\Actions\GenerateSpreadsheetTemplateXlsx;
use App\Filament\Resources\Concerns\ImportsSpreadsheetRows;
use App\Filament\Resources\Faculties\FacultyResource;
use App\Models\Faculty;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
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
                    ])
                    ->addActionLabel('Add another faculty')
                    ->defaultItems(1)
                    ->columns(1),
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
                    $path = app(GenerateSpreadsheetTemplateXlsx::class)->handle('Faculties', ['Name'], [
                        'How to fill in the Faculties sheet',
                        'One faculty per row, starting on row 2. Do not change the column heading.',
                        'Name: required. Must not already exist for this school.',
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
                        ->helperText('Column required: name')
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
                        fn (array $row): array => ['name' => $row['name'] ?? ''],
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
     * @param  array<int, array{name?: string}>  $rows
     */
    protected function createFaculties(array $rows): void
    {
        $schoolId = auth()->user()->school_id;

        $created = [];
        $failed = [];
        $seenNames = [];

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 1;
            $name = trim((string) ($row['name'] ?? ''));

            if ($name === '') {
                $failed[] = "Row {$rowNumber}: name is required.";

                continue;
            }

            if (in_array(Str::lower($name), $seenNames, true)) {
                $failed[] = "Row {$rowNumber} ({$name}): duplicate in this list.";

                continue;
            }

            if (Faculty::query()->where('school_id', $schoolId)->whereRaw('LOWER(name) = ?', [Str::lower($name)])->exists()) {
                $failed[] = "Row {$rowNumber} ({$name}): already exists.";

                continue;
            }

            try {
                Faculty::create([
                    'school_id' => $schoolId,
                    'name' => $name,
                ]);
            } catch (Throwable) {
                $failed[] = "Row {$rowNumber} ({$name}): could not be created.";

                continue;
            }

            $seenNames[] = Str::lower($name);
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
