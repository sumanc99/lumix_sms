<?php

use App\Filament\Resources\Concerns\ImportsSpreadsheetRows;
use Illuminate\Support\Facades\Storage;

/**
 * A hand-made CSV with natural-language, spaced headers ("Matric Number")
 * must read the same as one with the underscored keys the importers expect
 * ("matric_number") - see the bug this guards against: a bulk-create page's
 * own template used spaced headers while its import code read underscored
 * keys, so every row silently came back empty.
 */
function parseCsv(string $contents): array
{
    $harness = new class
    {
        use ImportsSpreadsheetRows;

        public function parse(string $path): array
        {
            return $this->parseSpreadsheetRows($path);
        }
    };

    Storage::fake('local');
    Storage::disk('local')->put('test.csv', $contents);

    return $harness->parse('test.csv');
}

it('normalizes a spaced header to the same key as its underscored form', function () {
    $spaced = parseCsv("Name,Matric Number,Guardian Email\nAda,LCT/001,guardian@example.test\n");
    $underscored = parseCsv("name,matric_number,guardian_email\nAda,LCT/001,guardian@example.test\n");

    expect($spaced)->toBe($underscored)
        ->and($spaced[0])->toBe(['name' => 'Ada', 'matric_number' => 'LCT/001', 'guardian_email' => 'guardian@example.test']);
});

it('collapses multiple spaces in a header into one underscore', function () {
    $rows = parseCsv("Credit   Units\n3\n");

    expect($rows[0])->toBe(['credit_units' => '3']);
});
