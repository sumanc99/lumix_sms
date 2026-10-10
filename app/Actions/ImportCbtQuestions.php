<?php

namespace App\Actions;

use App\Filament\Resources\Concerns\ImportsSpreadsheetRows;
use App\Models\CbtOption;
use App\Models\CbtQuestion;
use App\Models\CbtTest;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Bulk-adds multiple-choice and true/false questions (with their options and
 * marks) to a draft CBT from a spreadsheet or CSV. One question per row:
 *
 *   Question | Type | Marks | Option A … Option F | Correct Answer
 *
 * Every row is validated before anything is inserted. Rows that pass are
 * imported together; rows that fail are skipped and reported by their row
 * number (the header is row 1); a question already in the CBT is skipped, so
 * a corrected file can be uploaded again without duplicating anything. The
 * user must be allowed to edit the CBT (the Admin or Exam Officer of its
 * school, while it is a draft). Runs in the request; no queue.
 */
class ImportCbtQuestions
{
    use ImportsSpreadsheetRows;

    public const MAX_ROWS = 500;

    private const LETTERS = ['a', 'b', 'c', 'd', 'e', 'f'];

    /**
     * @return array{imported: int, failed: int, skipped: int, errors: array<int, string>, skippedRows: array<int, string>}
     */
    public function handle(CbtTest $cbt, User $user, string $storagePath): array
    {
        Gate::forUser($user)->authorize('update', $cbt);

        if (! in_array(strtolower(pathinfo($storagePath, PATHINFO_EXTENSION)), ['xlsx', 'csv'], true)) {
            throw new DomainException('Upload an Excel (.xlsx) or CSV file.');
        }

        try {
            $rows = $this->parseSpreadsheetRowsWithNumbers($storagePath);
        } catch (Throwable) {
            throw new DomainException('The file could not be read. Check it is a valid .xlsx or .csv file.');
        }

        if ($rows === []) {
            throw new DomainException('The file has no question rows. Fill in the template below its heading row.');
        }

        if (count($rows) > self::MAX_ROWS) {
            throw new DomainException('A file can hold at most '.self::MAX_ROWS.' questions. Split it and upload the parts one at a time.');
        }

        $first = $this->normalizeKeys(reset($rows));

        foreach ([['question', 'questiontext'], ['correct', 'correctanswer', 'answer']] as $aliases) {
            if (! array_intersect($aliases, array_keys($first))) {
                throw new DomainException("The file is missing the \"{$aliases[0]}\" column. Use the template's column headings.");
            }
        }

        $existing = $cbt->questions()->pluck('question_text')->map(fn (string $text): string => $this->fingerprint($text))->flip();

        $valid = [];
        $errors = [];
        $skipped = [];
        $seen = [];

        foreach ($rows as $rowNumber => $row) {
            $result = $this->parseRow($this->normalizeKeys($row));

            if (is_string($result)) {
                $errors[] = "Row {$rowNumber}: {$result}";

                continue;
            }

            $key = $this->fingerprint($result['question']);

            if ($existing->has($key)) {
                $skipped[] = "Row {$rowNumber}: already in this CBT, so it was skipped.";

                continue;
            }

            if (isset($seen[$key])) {
                $errors[] = "Row {$rowNumber}: the same question as row {$seen[$key]}.";

                continue;
            }

            $seen[$key] = $rowNumber;
            $valid[] = $result;
        }

        if ($valid !== []) {
            $this->insert($cbt, $valid);
        }

        return [
            'imported' => count($valid),
            'failed' => count($errors),
            'skipped' => count($skipped),
            'errors' => $errors,
            'skippedRows' => $skipped,
        ];
    }

    /**
     * Turns one row into a question with its options, or a message saying what is wrong.
     *
     * @param  array<string, string>  $row  keys already normalised
     * @return array{question: string, type: string, marks: int, options: array<int, array{text: string, correct: bool}>}|string
     */
    protected function parseRow(array $row): array|string
    {
        $question = $this->pick($row, ['question', 'questiontext']);

        if ($question === '') {
            return 'the question text is empty.';
        }

        if (mb_strlen($question) > 2000) {
            return 'the question is longer than 2000 characters.';
        }

        $type = match ($this->normalize($this->pick($row, ['type', 'questiontype']))) {
            '', 'mcq', 'multiplechoice', 'multichoice', 'm', 'objective' => 'mcq',
            'truefalse', 'tf', 'trueorfalse', 'boolean' => 'true_false',
            default => null,
        };

        if ($type === null) {
            return 'the type "'.$this->pick($row, ['type', 'questiontype']).'" is not supported yet. Use mcq or true_false.';
        }

        $marks = $this->pick($row, ['marks', 'mark', 'score', 'points']);

        if ($marks === '') {
            $marks = '1';
        }

        if (! ctype_digit($marks) || (int) $marks < 1 || (int) $marks > 100) {
            return 'marks must be a whole number from 1 to 100 (found "'.$marks.'").';
        }

        $correct = $this->pick($row, ['correct', 'correctanswer', 'answer']);

        if ($correct === '') {
            return 'the correct answer is empty.';
        }

        $options = $type === 'true_false' ? $this->trueFalseOptions($correct) : $this->multipleChoiceOptions($row, $correct);

        if (is_string($options)) {
            return $options;
        }

        return ['question' => $question, 'type' => $type, 'marks' => (int) $marks, 'options' => $options];
    }

    /**
     * @return array<int, array{text: string, correct: bool}>|string
     */
    protected function trueFalseOptions(string $correct): array|string
    {
        $answer = match ($this->normalize($correct)) {
            'true', 't', 'yes', 'y' => true,
            'false', 'f', 'no', 'n' => false,
            default => null,
        };

        if ($answer === null) {
            return 'the correct answer for a true/false question must be True or False (found "'.$correct.'").';
        }

        return [['text' => 'True', 'correct' => $answer], ['text' => 'False', 'correct' => ! $answer]];
    }

    /**
     * @param  array<string, string>  $row
     * @return array<int, array{text: string, correct: bool}>|string
     */
    protected function multipleChoiceOptions(array $row, string $correct): array|string
    {
        $options = [];

        foreach (self::LETTERS as $index => $letter) {
            $text = $this->pick($row, ["option{$letter}", 'option'.($index + 1), $letter]);

            if ($text === '') {
                continue;
            }

            if (mb_strlen($text) > 255) {
                return 'option '.strtoupper($letter).' is longer than 255 characters.';
            }

            $options[$letter] = $text;
        }

        if (count($options) < 2) {
            return 'a multiple-choice question needs at least two options.';
        }

        if (count(array_unique(array_map('mb_strtolower', $options))) !== count($options)) {
            return 'two options have the same text.';
        }

        if (preg_match('/[,;|]/', $correct)) {
            return 'only one correct answer is supported.';
        }

        // the answer is the option's letter (A-F) or its exact text
        $letter = strtolower($correct);
        $chosen = strlen($letter) === 1 && in_array($letter, self::LETTERS, true) ? $letter : array_search(mb_strtolower($correct), array_map('mb_strtolower', $options), true);

        if ($chosen === false || ! isset($options[$chosen])) {
            return 'the correct answer "'.$correct.'" is not one of the options.';
        }

        return collect($options)->map(fn (string $text, string $key): array => ['text' => $text, 'correct' => $key === $chosen])->values()->all();
    }

    /**
     * Adds the questions after the CBT's existing ones, and their options, in a
     * fixed handful of queries.
     *
     * @param  array<int, array{question: string, type: string, marks: int, options: array<int, array{text: string, correct: bool}>}>  $questions
     */
    protected function insert(CbtTest $cbt, array $questions): void
    {
        DB::transaction(function () use ($cbt, $questions): void {
            $start = ((int) $cbt->questions()->max('order')) + 1;
            $now = now();

            CbtQuestion::insert(collect($questions)->values()->map(fn (array $question, int $index): array => [
                'cbt_test_id' => $cbt->id,
                'question_text' => $question['question'],
                'type' => $question['type'],
                'marks' => $question['marks'],
                'order' => $start + $index,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());

            $ids = CbtQuestion::query()
                ->where('cbt_test_id', $cbt->id)
                ->where('order', '>=', $start)
                ->pluck('id', 'order');

            CbtOption::insert(collect($questions)->values()->flatMap(fn (array $question, int $index) => collect($question['options'])->map(fn (array $option, int $position): array => [
                'cbt_question_id' => $ids[$start + $index],
                'option_text' => $option['text'],
                'is_correct' => $option['correct'],
                'order' => $position,
                'created_at' => $now,
                'updated_at' => $now,
            ]))->all());
        });
    }

    /**
     * @param  array<string, string>  $row
     * @return array<string, string>
     */
    protected function normalizeKeys(array $row): array
    {
        $normalised = [];

        foreach ($row as $key => $value) {
            $normalised[$this->normalize((string) $key)] = trim((string) $value);
        }

        return $normalised;
    }

    /**
     * Lower-case letters and digits only, so "Option A", "option_a" and "OptionA" match.
     */
    protected function normalize(string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower($value)) ?? '';
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<int, string>  $keys
     */
    protected function pick(array $row, array $keys): string
    {
        foreach ($keys as $key) {
            if (isset($row[$key]) && $row[$key] !== '') {
                return $row[$key];
            }
        }

        return '';
    }

    /**
     * A question's text with case, spacing and punctuation ignored, to spot repeats.
     */
    protected function fingerprint(string $text): string
    {
        return $this->normalize($text);
    }
}
