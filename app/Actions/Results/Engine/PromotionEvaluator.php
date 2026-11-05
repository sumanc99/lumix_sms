<?php

namespace App\Actions\Results\Engine;

use DomainException;

/**
 * Applies promotion rules to a student: the rules are tried in order and the
 * first whose criteria all hold decides. On the final level of a path only
 * Promote graduates; any other outcome that would move the student up keeps
 * them on the final level.
 */
final class PromotionEvaluator
{
    /**
     * @param  array<int, PromotionRuleSnapshot>  $rules
     *
     * @throws DomainException when no rule matches (a validated set always ends with one that does)
     */
    public function evaluate(array $rules, PromotionFacts $facts): PromotionResult
    {
        $report = [];

        foreach (array_values($rules) as $index => $rule) {
            $criteria = [];

            foreach ($rule->criteria as $criterion => $value) {
                $criteria[] = ['criterion' => $criterion, ...$this->check($criterion, $value, $facts)];
            }

            $matched = ! in_array(false, array_column($criteria, 'held'), true);
            $report[] = ['rule' => $index + 1, 'outcome' => $rule->outcome, 'matched' => $matched, 'criteria' => $criteria];

            if ($matched) {
                return new PromotionResult($index, $rule->outcome, $this->movement($rule, $facts), $rule->setsAcademicStatus, $report);
            }
        }

        throw new DomainException('No promotion rule matched; the last rule must have no conditions.');
    }

    private function movement(PromotionRuleSnapshot $rule, PromotionFacts $facts): string
    {
        if (! $facts->isFinalLevel || $rule->levelMovement !== 'next') {
            return $rule->levelMovement;
        }

        return $rule->outcome === 'promote' ? 'graduate' : 'final_stay';
    }

    /**
     * @return array{required: string, actual: string, held: bool}
     */
    private function check(string $criterion, string $value, PromotionFacts $facts): array
    {
        $point = fn (?int $cgpa): string => $cgpa === null ? 'none' : Scaled::format($cgpa, Scaled::POINT);

        return match ($criterion) {
            'min_cgpa' => [
                'required' => "at least {$value}",
                'actual' => $point($facts->cgpa),
                'held' => $facts->cgpa !== null && $facts->cgpa >= Scaled::parse($value, Scaled::POINT),
            ],
            'min_earned_units' => [
                'required' => "at least {$value}",
                'actual' => (string) $facts->yearEarnedUnits,
                'held' => $facts->yearEarnedUnits >= (int) $value,
            ],
            'min_earned_ratio' => [
                'required' => "at least {$value}%",
                'actual' => $facts->yearRegisteredUnits === 0 ? 'no units' : Scaled::format(RoundingMode::Down->divide($facts->yearEarnedUnits * 10000, $facts->yearRegisteredUnits), 2).'%',
                // earned / registered >= value%, compared exactly
                'held' => $facts->yearRegisteredUnits > 0 && $facts->yearEarnedUnits * 10000 >= Scaled::parse($value, 2) * $facts->yearRegisteredUnits,
            ],
            'max_failed_courses' => [
                'required' => "at most {$value}",
                'actual' => (string) $facts->outstandingCourses,
                'held' => $facts->outstandingCourses <= (int) $value,
            ],
            'max_outstanding_units' => [
                'required' => "at most {$value}",
                'actual' => (string) $facts->outstandingUnits,
                'held' => $facts->outstandingUnits <= (int) $value,
            ],
            'must_pass_courses' => $this->mustPass($value, $facts),
            'previous_session_outcome' => [
                'required' => $value,
                'actual' => $facts->previousOutcome ?? 'none recorded',
                'held' => $facts->previousOutcome === $value,
            ],
            default => throw new DomainException("Unknown promotion criterion: {$criterion}."),
        };
    }

    /**
     * Codes compared without spaces or case: "GST 101" is "gst101".
     *
     * @return array{required: string, actual: string, held: bool}
     */
    private function mustPass(string $value, PromotionFacts $facts): array
    {
        $normalise = fn (string $code): string => mb_strtoupper(preg_replace('/\s+/', '', $code) ?? '');
        $passed = array_map($normalise, $facts->passedCodes);
        $missing = array_values(array_filter(
            array_map('trim', explode(',', $value)),
            fn (string $code): bool => ! in_array($normalise($code), $passed, true),
        ));

        return [
            'required' => "passed {$value}",
            'actual' => $missing === [] ? 'all passed' : 'not passed: '.implode(', ', $missing),
            'held' => $missing === [],
        ];
    }
}
