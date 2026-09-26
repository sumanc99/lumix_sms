<?php

namespace App\Filament\Resources\Concerns;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Parses an uploaded CSV/XLSX file (from the local disk) into plain PHP
 * arrays, synchronously, in the current request. No queues, jobs, or
 * background processing are involved.
 */
trait ImportsSpreadsheetRows
{
    /**
     * @return array<int, array<string, string>> rows keyed by the lower-cased, trimmed, space-to-underscore column headers from the first row
     */
    protected function parseSpreadsheetRows(string $storagePath): array
    {
        return array_values($this->parseSpreadsheetRowsWithNumbers($storagePath));
    }

    /**
     * The same rows, keyed by their row number in the file (the header is row
     * 1, so the first data row is 2), so errors can point at the right row.
     * Blank rows are skipped but do not shift the numbers.
     *
     * @return array<int, array<string, string>>
     */
    protected function parseSpreadsheetRowsWithNumbers(string $storagePath): array
    {
        $fullPath = Storage::disk('local')->path($storagePath);
        $extension = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));

        $reader = match ($extension) {
            'csv' => new CsvReader,
            'xlsx' => new XlsxReader,
            default => null,
        };

        if (! $reader) {
            return [];
        }

        $rows = [];
        $headers = [];
        $isFirstRow = true;

        $reader->open($fullPath);

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $rowNumber => $row) {
                $cells = array_map(
                    fn ($value): string => trim((string) $value),
                    $row->toArray(),
                );

                if ($isFirstRow) {
                    // "Matric Number", "matric_number" and "matric number" must all reach the
                    // importer as the same key, whichever the template or a hand-made file uses.
                    $headers = array_map(fn (string $value): string => preg_replace('/\s+/', '_', Str::lower($value)) ?? '', $cells);
                    $isFirstRow = false;

                    continue;
                }

                if (implode('', $cells) === '') {
                    continue;
                }

                $length = min(count($headers), count($cells));

                $rows[(int) $rowNumber] = array_combine(
                    array_slice($headers, 0, $length),
                    array_slice($cells, 0, $length),
                );
            }

            break;
        }

        $reader->close();

        return $rows;
    }
}
