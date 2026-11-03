<?php

namespace App\Filament\Resources\Levels\Pages;

use App\Actions\ChangeLevelProgrammeType;
use App\Actions\GenerateSpreadsheetTemplateXlsx;
use App\Filament\Resources\Concerns\ImportsSpreadsheetRows;
use App\Filament\Resources\Levels\LevelResource;
use App\Models\Level;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class BulkCreateLevels extends Page
{
    use ImportsSpreadsheetRows;

    protected static string $resource = LevelResource::class;

    protected string $view = 'filament.resources.levels.pages.bulk-create-levels';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** @var array<int, string> */
    public array $created = [];

    /** @var array<int, string> */
    public array $failed = [];

    public bool $hasProcessed = false;

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->can('create', Level::class) ?? false;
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
                    ->label('Levels')
                    ->schema([
                        TextInput::make('name')
                            ->label('Name')
                            ->required()
                            ->maxLength(255)
                            ->helperText('Shown to users, e.g. "100 Level".'),
                        TextInput::make('code')
                            ->required()
                            ->maxLength(20)
                            ->alphaDash()
                            ->helperText('Short value saved on each student, e.g. "100L". Cannot be changed later.'),
                        Select::make('programme_type')
                            ->label('Programme type')
                            ->options(Level::PROGRAMME_TYPES)
                            ->required(),
                        TextInput::make('sort_order')
                            ->numeric()->integer()->minValue(0)->default(0)
                            ->helperText('Lower numbers appear first.'),
                    ])
                    ->addActionLabel('Add another level')
                    ->defaultItems(1)
                    ->columns(4),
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
                        'Levels',
                        ['Name', 'Code', 'Programme Type', 'Sort Order'],
                        [
                            'How to fill in the Levels sheet',
                            'One level per row, starting on row 2. Do not change the column headings.',
                            'Name: required, e.g. "100 Level". Shown to users.',
                            'Code: required, e.g. "100L". This is the short value saved on each student and course; it cannot be changed after the level is created.',
                            'Programme Type: required, Degree or Diploma. Degree and Diploma levels are kept apart, so a student only takes carryover courses from levels of their own programme.',
                            'Sort Order: optional whole number, 0 or more. Lower numbers appear first. Leave blank for 0.',
                            'Name and Code must each be unique within this school.',
                        ],
                    );

                    return response()->streamDownload(
                        function () use ($path): void {
                            readfile($path);
                            @unlink($path);
                        },
                        'levels-template.xlsx',
                        ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
                    );
                }),
            Action::make('import')
                ->label('Import from file')
                ->schema([
                    FileUpload::make('file')
                        ->label('CSV or Excel file')
                        ->helperText('Columns: name, code, programme_type (Degree or Diploma), sort_order (optional)')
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

                    $this->createLevels(array_map(fn (array $row): array => [
                        'name' => $row['name'] ?? '',
                        'code' => $row['code'] ?? '',
                        'programme_type' => $row['programme_type'] ?? '',
                        'sort_order' => $row['sort_order'] ?? '0',
                    ], $rows));
                }),
            Action::make('process')
                ->label('Create levels')
                ->action('process'),
        ];
    }

    public function process(): void
    {
        $rows = $this->form->getState()['rows'] ?? [];

        $this->createLevels($rows);

        $this->form->fill();
    }

    /**
     * @param  array<int, array{name?: string, code?: string, programme_type?: string|null, sort_order?: int|string|null}>  $rows
     */
    protected function createLevels(array $rows): void
    {
        $schoolId = auth()->user()->school_id;

        $created = [];
        $failed = [];
        $seenNames = [];
        $seenCodes = [];

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 1;
            $name = trim((string) ($row['name'] ?? ''));
            $code = trim((string) ($row['code'] ?? ''));
            $programmeType = Str::lower(trim((string) ($row['programme_type'] ?? '')));
            $sortOrder = trim((string) ($row['sort_order'] ?? ''));
            $sortOrder = $sortOrder === '' ? 0 : (int) $sortOrder;

            if ($name === '' || $code === '') {
                $failed[] = "Row {$rowNumber}: name and code are required.";

                continue;
            }

            if (! preg_match('/^[A-Za-z0-9_-]+$/', $code)) {
                $failed[] = "Row {$rowNumber} ({$code}): code may only contain letters, numbers, dashes and underscores.";

                continue;
            }

            if (! array_key_exists($programmeType, Level::PROGRAMME_TYPES)) {
                $failed[] = "Row {$rowNumber} ({$code}): programme type must be Degree or Diploma.";

                continue;
            }

            if (in_array(Str::lower($name), $seenNames, true) || in_array(Str::lower($code), $seenCodes, true)) {
                $failed[] = "Row {$rowNumber} ({$code}): duplicate in this list.";

                continue;
            }

            if (
                Level::query()->where('school_id', $schoolId)->whereRaw('LOWER(name) = ?', [Str::lower($name)])->exists()
                || Level::query()->where('school_id', $schoolId)->whereRaw('LOWER(code) = ?', [Str::lower($code)])->exists()
            ) {
                $failed[] = "Row {$rowNumber} ({$code}): already exists.";

                continue;
            }

            try {
                DB::transaction(function () use ($schoolId, $name, $code, $sortOrder, $programmeType): void {
                    $level = Level::create([
                        'school_id' => $schoolId,
                        'name' => $name,
                        'code' => $code,
                        'sort_order' => $sortOrder,
                    ]);

                    // recorded with who chose it, like a single new level
                    app(ChangeLevelProgrammeType::class)->handle($level, $programmeType, auth()->user());
                });
            } catch (Throwable) {
                $failed[] = "Row {$rowNumber} ({$code}): could not be created.";

                continue;
            }

            $seenNames[] = Str::lower($name);
            $seenCodes[] = Str::lower($code);
            $created[] = "{$code} — {$name}";
        }

        $this->created = $created;
        $this->failed = $failed;
        $this->hasProcessed = true;

        $notification = Notification::make()
            ->title(count($created).' level(s) created, '.count($failed).' failed.');

        $failed === [] ? $notification->success() : $notification->warning();

        $notification->send();
    }
}
