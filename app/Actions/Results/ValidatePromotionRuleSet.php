<?php

namespace App\Actions\Results;

use App\Actions\Results\Engine\Scaled;
use App\Models\PromotionRule;
use App\Models\PromotionRuleCriterion;
use InvalidArgumentException;

/**
 * Everything wrong with a promotion rule set, in words an Admin can act on,
 * and the criteria of a rule in their stored form. Rules are tried in order
 * and the first whose criteria all hold wins, so: every rule but the last
 * needs at least one criterion (one without would hide every rule after it),
 * and the last has none (it is the outcome for everyone else). A rule that
 * withdraws a student must take them off their level, and only such a rule
 * may.
 */
class ValidatePromotionRuleSet
{
    /**
     * @param  array{rules?: array<int|string, array<string, mixed>>}  $data  each rule: outcome, level_movement, sets_academic_status and one field per criterion (blank = not used)
     * @return array<int, string> empty when the set is valid
     */
    public function problems(array $data): array
    {
        $rules = array_values($data['rules'] ?? []);

        if ($rules === []) {
            return ['Add at least one rule.'];
        }

        $problems = [];
        $last = count($rules) - 1;

        foreach ($rules as $index => $rule) {
            $name = 'Rule '.($index + 1);
            $outcome = (string) ($rule['outcome'] ?? '');
            $movement = (string) ($rule['level_movement'] ?? '');
            $status = filled($rule['sets_academic_status'] ?? null) ? (string) $rule['sets_academic_status'] : null;

            if (! array_key_exists($outcome, PromotionRule::OUTCOMES)) {
                $problems[] = "{$name} needs an outcome.";
            }

            if (! array_key_exists($movement, PromotionRule::LEVEL_MOVEMENTS)) {
                $problems[] = "{$name} needs to say where the student goes.";
            }

            if ($status !== null && ! array_key_exists($status, PromotionRule::SETS_STATUSES)) {
                $problems[] = "{$name} sets a status that can't be set by a rule.";
            }

            if (($status !== null) !== ($movement === 'none')) {
                $problems[] = "{$name}: a student who leaves (no level) must be marked withdrawn, and only a student who leaves can be.";
            }

            $criteria = $this->readCriteria($rule, $name, $problems);

            if ($index === $last && $criteria !== []) {
                $problems[] = "The last rule ({$name}) must have no conditions, so every student gets an outcome. Add a rule without conditions at the end.";
            }

            if ($index !== $last && $criteria === []) {
                $problems[] = "{$name} has no conditions, so every student would stop there and the rules after it would never be used. Give it a condition or move it to the end.";
            }
        }

        return $problems;
    }

    /**
     * A valid rule's criteria in their stored form, e.g. ['min_cgpa' => '1.00'].
     *
     * @param  array<string, mixed>  $rule
     * @return array<string, string>
     *
     * @throws InvalidArgumentException when a criterion's value is not valid
     */
    public function criteria(array $rule): array
    {
        $problems = [];
        $criteria = $this->readCriteria($rule, 'The rule', $problems);

        if ($problems !== []) {
            throw new InvalidArgumentException(implode(' ', $problems));
        }

        return $criteria;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @param  array<int, string>  $problems
     * @return array<string, string> the criteria that are used, normalised
     */
    protected function readCriteria(array $rule, string $name, array &$problems): array
    {
        $criteria = [];

        foreach (PromotionRuleCriterion::CRITERIA as $key => [$label, $kind]) {
            $value = $rule[$key] ?? null;

            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            $normalised = $this->normalise($kind, $value);

            if ($normalised === null) {
                $problems[] = "{$name}: \"{$label}\" ".match ($kind) {
                    'point' => 'must be a CGPA from 0 to 10 with at most 2 decimals.',
                    'units' => 'must be a whole number of 0 or more.',
                    'percent' => 'must be a percentage from 0 to 100.',
                    'courses' => 'must list at least one course code.',
                    'outcome' => 'must be one of the outcomes.',
                    default => 'is not valid.',
                };

                continue;
            }

            $criteria[$key] = $normalised;
        }

        return $criteria;
    }

    protected function normalise(string $kind, mixed $value): ?string
    {
        try {
            return match ($kind) {
                'point' => ($point = Scaled::parse((string) $value, Scaled::POINT)) <= 1000 ? Scaled::format($point, Scaled::POINT) : null,
                'percent' => ($percent = Scaled::parse((string) $value, 2)) <= 10000 ? Scaled::format($percent, 2) : null,
                'units' => preg_match('/^\d+$/', trim((string) $value)) ? (string) (int) $value : null,
                'courses' => $this->courseList((string) $value),
                'outcome' => array_key_exists((string) $value, PromotionRule::OUTCOMES) ? (string) $value : null,
                default => null,
            };
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * "gst101, GST 102;csc201" => "GST101, GST 102, CSC201": upper case,
     * each code once, in the order given.
     */
    protected function courseList(string $value): ?string
    {
        $codes = array_values(array_unique(array_filter(array_map(
            fn (string $code): string => mb_strtoupper(preg_replace('/\s+/', ' ', trim($code)) ?? ''),
            preg_split('/[,;\n]+/', $value) ?: [],
        ))));

        return $codes === [] ? null : implode(', ', $codes);
    }
}
