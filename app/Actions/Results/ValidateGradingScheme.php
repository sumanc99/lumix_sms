<?php

namespace App\Actions\Results;

use App\Actions\Results\Engine\RoundingMode;
use App\Actions\Results\Engine\Scaled;
use App\Models\ClassificationBand;
use InvalidArgumentException;

/**
 * Everything wrong with a grading scheme's values, in words an Admin can
 * act on. Score bands must cover 0 to the course total with no gaps or
 * overlaps (at the scheme's score precision), have at least one pass and
 * one fail band with every pass band above every fail band, unique labels,
 * and grade points from 0 to the maximum that never go down as scores go
 * up. Classification bands of one kind must not overlap or leave gaps
 * between them, and stay within 0 to the maximum grade point.
 */
class ValidateGradingScheme
{
    /**
     * @param  array{course_total_score?: mixed, score_precision?: mixed, score_rounding?: mixed, max_grade_point?: mixed, result_decimals?: mixed, result_rounding?: mixed, bands?: array<int|string, array<string, mixed>>, classification_bands?: array<int|string, array<string, mixed>>}  $data
     * @return array<int, string> empty when the scheme is valid
     */
    public function problems(array $data): array
    {
        $problems = [];

        $precision = $this->wholeNumberIn($data['score_precision'] ?? null, 0, 2, 'Score decimals', $problems);
        $decimals = $this->wholeNumberIn($data['result_decimals'] ?? null, 0, 2, 'GPA decimals', $problems);

        foreach (['score_rounding' => 'Score rounding', 'result_rounding' => 'GPA rounding'] as $key => $label) {
            if (RoundingMode::tryFrom((string) ($data[$key] ?? '')) === null) {
                $problems[] = "{$label} must be one of the listed rounding modes.";
            }
        }

        $total = $this->number($data['course_total_score'] ?? null, Scaled::SCORE, 'Course total', $problems);
        $maxPoint = $this->number($data['max_grade_point'] ?? null, Scaled::POINT, 'Maximum grade point', $problems);

        if ($total === 0) {
            $problems[] = 'Course total must be more than 0.';
        }

        if ($maxPoint === 0) {
            $problems[] = 'Maximum grade point must be more than 0.';
        }

        if ($problems !== []) {
            return $problems;
        }

        return [
            ...$this->bandProblems(array_values($data['bands'] ?? []), $total, $precision, $maxPoint),
            ...$this->classificationProblems(array_values($data['classification_bands'] ?? []), $maxPoint, $decimals),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, string>
     */
    protected function bandProblems(array $rows, int $total, int $precision, int $maxPoint): array
    {
        if ($rows === []) {
            return ['Add at least one grade band.'];
        }

        $problems = [];
        $bands = [];

        foreach ($rows as $index => $row) {
            $name = filled($row['label'] ?? null) ? '"'.trim((string) $row['label']).'"' : 'Band '.($index + 1);

            if (blank($row['label'] ?? null)) {
                $problems[] = "{$name} needs a label.";
            }

            $min = $this->number($row['min_score'] ?? null, Scaled::SCORE, "{$name} lowest score", $problems);
            $max = $this->number($row['max_score'] ?? null, Scaled::SCORE, "{$name} highest score", $problems);
            $point = $this->number($row['grade_point'] ?? null, Scaled::POINT, "{$name} grade point", $problems);

            if ($min === null || $max === null || $point === null) {
                continue;
            }

            foreach (['lowest' => $min, 'highest' => $max] as $which => $value) {
                if (! Scaled::hasAtMostDecimals($value, Scaled::SCORE, $precision)) {
                    $problems[] = "{$name} {$which} score has more decimals than the {$precision} scores are rounded to.";
                }
            }

            if ($min > $max) {
                $problems[] = "{$name} starts above where it ends.";
            }

            if ($point > $maxPoint) {
                $problems[] = "{$name} grade point is above the maximum of ".Scaled::format($maxPoint, Scaled::POINT).'.';
            }

            $bands[] = ['name' => $name, 'label' => mb_strtolower(trim((string) ($row['label'] ?? ''))), 'min' => $min, 'max' => $max, 'point' => $point, 'pass' => (bool) ($row['is_pass'] ?? false)];
        }

        if ($problems !== []) {
            return $problems;
        }

        $repeated = array_keys(array_filter(array_count_values(array_column($bands, 'label')), fn (int $count): bool => $count > 1));

        if ($repeated !== []) {
            $problems[] = 'Each band needs its own label; used more than once: '.implode(', ', $repeated).'.';
        }

        usort($bands, fn (array $a, array $b): int => $a['min'] <=> $b['min']);
        $step = 10 ** (Scaled::SCORE - $precision);
        $show = fn (int $value): string => Scaled::format($value, Scaled::SCORE, $precision);

        if ($bands[0]['min'] !== 0) {
            $problems[] = 'The lowest band must start at 0; no band covers scores below '.$show($bands[0]['min']).'.';
        }

        if (end($bands)['max'] !== $total) {
            $problems[] = 'The highest band must end at the course total of '.$show($total).'.';
        }

        foreach (array_slice($bands, 1, null, true) as $i => $band) {
            $previous = $bands[$i - 1];

            if ($band['min'] <= $previous['max']) {
                $problems[] = "{$previous['name']} and {$band['name']} overlap.";
            } elseif ($band['min'] !== $previous['max'] + $step) {
                $problems[] = 'No band covers the scores between '.$show($previous['max']).' and '.$show($band['min']).'.';
            }

            if ($band['point'] < $previous['point']) {
                $problems[] = "{$band['name']} has a lower grade point than {$previous['name']}, which is for lower scores.";
            }

            if ($previous['pass'] && ! $band['pass']) {
                $problems[] = "{$band['name']} is a fail but {$previous['name']}, for lower scores, is a pass.";
            }
        }

        if (! in_array(true, array_column($bands, 'pass'), true)) {
            $problems[] = 'At least one band must be a pass.';
        }

        if (! in_array(false, array_column($bands, 'pass'), true)) {
            $problems[] = 'At least one band must be a fail.';
        }

        return $problems;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, string>
     */
    protected function classificationProblems(array $rows, int $maxPoint, int $decimals): array
    {
        $problems = [];
        $byKind = [];

        foreach ($rows as $index => $row) {
            $name = filled($row['label'] ?? null) ? '"'.trim((string) $row['label']).'"' : 'Class '.($index + 1);
            $kind = (string) ($row['kind'] ?? '');

            if (! array_key_exists($kind, ClassificationBand::KINDS)) {
                $problems[] = "{$name} needs a kind (final class or standing).";

                continue;
            }

            if (blank($row['label'] ?? null)) {
                $problems[] = "{$name} needs a label.";
            }

            $min = $this->number($row['min_cgpa'] ?? null, Scaled::POINT, "{$name} lowest CGPA", $problems);
            $max = $this->number($row['max_cgpa'] ?? null, Scaled::POINT, "{$name} highest CGPA", $problems);

            if ($min === null || $max === null) {
                continue;
            }

            foreach (['lowest' => $min, 'highest' => $max] as $which => $value) {
                if (! Scaled::hasAtMostDecimals($value, Scaled::POINT, $decimals)) {
                    $problems[] = "{$name} {$which} CGPA has more decimals than the {$decimals} GPAs are rounded to.";
                }
            }

            if ($min > $max) {
                $problems[] = "{$name} starts above where it ends.";
            }

            if ($max > $maxPoint) {
                $problems[] = "{$name} goes above the maximum grade point of ".Scaled::format($maxPoint, Scaled::POINT).'.';
            }

            $byKind[$kind][] = ['name' => $name, 'label' => mb_strtolower(trim((string) ($row['label'] ?? ''))), 'min' => $min, 'max' => $max];
        }

        if ($problems !== []) {
            return $problems;
        }

        $step = 10 ** (Scaled::POINT - $decimals);

        foreach ($byKind as $kind => $classes) {
            $repeated = array_keys(array_filter(array_count_values(array_column($classes, 'label')), fn (int $count): bool => $count > 1));

            if ($repeated !== []) {
                $problems[] = 'Each '.ClassificationBand::KINDS[$kind].' needs its own label; used more than once: '.implode(', ', $repeated).'.';
            }

            usort($classes, fn (array $a, array $b): int => $a['min'] <=> $b['min']);

            foreach (array_slice($classes, 1, null, true) as $i => $class) {
                $previous = $classes[$i - 1];

                if ($class['min'] <= $previous['max']) {
                    $problems[] = "{$previous['name']} and {$class['name']} overlap.";
                } elseif ($class['min'] !== $previous['max'] + $step) {
                    $problems[] = 'No '.ClassificationBand::KINDS[$kind].' covers a CGPA between '.Scaled::format($previous['max'], Scaled::POINT, $decimals).' and '.Scaled::format($class['min'], Scaled::POINT, $decimals).'.';
                }
            }
        }

        return $problems;
    }

    /**
     * @param  array<int, string>  $problems
     */
    protected function number(mixed $value, int $scale, string $label, array &$problems): ?int
    {
        if (blank($value)) {
            $problems[] = "{$label} is required.";

            return null;
        }

        try {
            return Scaled::parse((string) $value, $scale);
        } catch (InvalidArgumentException) {
            $problems[] = "{$label} must be a number of 0 or more with at most {$scale} decimals.";

            return null;
        }
    }

    /**
     * @param  array<int, string>  $problems
     */
    protected function wholeNumberIn(mixed $value, int $min, int $max, string $label, array &$problems): int
    {
        if (! is_numeric($value) || (int) $value != $value || $value < $min || $value > $max) {
            $problems[] = "{$label} must be a whole number from {$min} to {$max}.";

            return $min;
        }

        return (int) $value;
    }
}
