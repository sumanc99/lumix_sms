<?php

namespace App\Actions\Results;

/**
 * Starting points a school copies and then checks, matching the grading
 * scheme templates. Every value must be confirmed by the school before use.
 */
class PromotionRuleSetTemplates
{
    /**
     * @return array<string, string> key => name
     */
    public static function options(): array
    {
        return array_map(fn (array $template): string => $template['name'], self::all());
    }

    /**
     * Promote at or above the pass CGPA; below it, withdraw a student who was
     * already on probation last year, otherwise put them on probation (they
     * still move up).
     *
     * @return array<string, array{name: string, rules: array<int, array<string, mixed>>}>
     */
    public static function all(): array
    {
        $rules = fn (string $passCgpa): array => [
            ['outcome' => 'promote', 'level_movement' => 'next', 'sets_academic_status' => null, 'min_cgpa' => $passCgpa],
            ['outcome' => 'withdraw', 'level_movement' => 'none', 'sets_academic_status' => 'withdrawn', 'previous_session_outcome' => 'probation'],
            ['outcome' => 'probation', 'level_movement' => 'next', 'sets_academic_status' => null],
        ];

        return [
            GradingSchemeTemplates::UNIVERSITY_5_POINT => ['name' => 'Nigerian University promotion', 'rules' => $rules('1.00')],
            GradingSchemeTemplates::POLYTECHNIC_4_POINT => ['name' => 'Nigerian Polytechnic promotion', 'rules' => $rules('2.00')],
        ];
    }
}
