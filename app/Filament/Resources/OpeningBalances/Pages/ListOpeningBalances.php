<?php

namespace App\Filament\Resources\OpeningBalances\Pages;

use App\Actions\Results\GenerateOpeningBalanceXlsx;
use App\Actions\Results\ImportOpeningBalances;
use App\Filament\Resources\OpeningBalances\OpeningBalanceResource;
use App\Models\OpeningBalance;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\UnorderedList;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListOpeningBalances extends ListRecords
{
    protected static string $resource = OpeningBalanceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('checkReport')
                ->label('Check report')
                ->icon(Heroicon::OutlinedDocumentMagnifyingGlass)
                ->color('gray')
                ->tooltip('Every balance with the school\'s CGPA beside Lumix\'s, and the outstanding courses not linked (Excel)')
                ->action(fn (): StreamedResponse => $this->download(app(GenerateOpeningBalanceXlsx::class)->checkReport(auth()->user()->school_id), 'opening-balance-check.xlsx')),
            Action::make('downloadTemplate')
                ->label('Download template')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->visible(fn (): bool => auth()->user()->can('create', OpeningBalance::class))
                ->action(fn (): StreamedResponse => $this->download(app(GenerateOpeningBalanceXlsx::class)->template(), 'opening-balances-template.xlsx')),
            Action::make('import')
                ->label('Import')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->visible(fn (): bool => auth()->user()->can('create', OpeningBalance::class))
                ->modalWidth('3xl')
                ->modalSubmitActionLabel('Check and import')
                ->schema([
                    Text::make('Before you upload:')->weight('semibold'),
                    UnorderedList::make(array_map(fn (string $line): Text => Text::make($line), GenerateOpeningBalanceXlsx::INSTRUCTIONS))->size('sm'),
                    FileUpload::make('file')
                        ->label('Filled-in template (.xlsx)')
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                        ->disk('local')
                        ->directory('opening-balance-imports')
                        ->visibility('private')
                        ->maxSize(10240)
                        ->required(),
                    Textarea::make('reason')
                        ->label('Reason for replacing balances')
                        ->rows(2)
                        ->helperText('Only needed when students in the file already have an opening balance, e.g. "Registry sent corrected totals".'),
                ])
                ->action(function (array $data): ?StreamedResponse {
                    $path = Storage::disk('local')->path($data['file']);

                    try {
                        $result = app(ImportOpeningBalances::class)->handle(auth()->user()->school_id, auth()->user(), $path, basename($data['file']), $data['reason'] ?? null);
                    } finally {
                        Storage::disk('local')->delete($data['file']);
                    }

                    $errors = count($result['errors']);
                    $warnings = count($result['warnings']);

                    if (! $result['imported']) {
                        Notification::make()->danger()->persistent()
                            ->title('Nothing was imported')
                            ->body(($errors === 1 ? $result['errors'][0]['message'] : "{$errors} problems were found.").' The report with every problem is downloading; fix them and upload again.')
                            ->send();
                    } else {
                        Notification::make()->success()->persistent()
                            ->title("{$result['import']->balances_count} opening balance(s) imported, with {$result['import']->courses_count} outstanding course(s)")
                            ->body($warnings > 0 ? "{$warnings} warning(s) to look at: the report is downloading." : 'No warnings.')
                            ->send();
                    }

                    return $errors + $warnings > 0
                        ? $this->download(app(GenerateOpeningBalanceXlsx::class)->report($result['errors'], $result['warnings']), 'opening-balance-report.xlsx')
                        : null;
                }),
        ];
    }

    protected function download(string $path, string $name): StreamedResponse
    {
        return response()->streamDownload(function () use ($path): void {
            readfile($path);
            @unlink($path);
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
