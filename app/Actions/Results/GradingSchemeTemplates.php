<?php

namespace App\Actions\Results;

/**
 * Starting points a school copies and then checks; nothing here is used
 * directly. Every value must be confirmed by the school before use.
 */
class GradingSchemeTemplates
{
    public const UNIVERSITY_5_POINT = 'nigerian_university_5_point';

    public const POLYTECHNIC_4_POINT = 'nigerian_polytechnic_4_point';

    /**
     * @return array<string, string> key => name
     */
    public static function options(): array
    {
        return array_map(fn (array $template): string => $template['name'], self::all());
    }

    /**
     * Bands lowest scores first. Both: course total 100, scores rounded to a
     * whole number (half up) before banding, GPA to 2 decimals (half up).
     *
     * @return array<string, array{name: string, course_total_score: string, score_precision: int, score_rounding: string, max_grade_point: string, result_decimals: int, result_rounding: string, bands: array<int, array{label: string, min_score: string, max_score: string, grade_point: string, is_pass: bool, remark: string}>, classification_bands: array<int, array{kind: string, label: string, min_cgpa: string, max_cgpa: string}>}>
     */
    public static function all(): array
    {
        $common = ['course_total_score' => '100', 'score_precision' => 0, 'score_rounding' => 'half_up', 'result_decimals' => 2, 'result_rounding' => 'half_up'];
        $band = fn (string $label, string $min, string $max, string $point, string $remark): array => ['label' => $label, 'min_score' => $min, 'max_score' => $max, 'grade_point' => $point, 'is_pass' => $point !== '0', 'remark' => $remark];
        $class = fn (string $label, string $min, string $max): array => ['kind' => 'final', 'label' => $label, 'min_cgpa' => $min, 'max_cgpa' => $max];

        return [
            self::UNIVERSITY_5_POINT => ['name' => 'Nigerian University 5-point', 'max_grade_point' => '5', ...$common,
                'bands' => [
                    $band('F', '0', '39', '0', 'Fail'),
                    $band('E', '40', '44', '1', 'Pass'),
                    $band('D', '45', '49', '2', 'Fair'),
                    $band('C', '50', '59', '3', 'Good'),
                    $band('B', '60', '69', '4', 'Very good'),
                    $band('A', '70', '100', '5', 'Excellent'),
                ],
                'classification_bands' => [
                    $class('Pass', '1.00', '1.49'),
                    $class('Third Class', '1.50', '2.39'),
                    $class('Second Class Lower', '2.40', '3.49'),
                    $class('Second Class Upper', '3.50', '4.49'),
                    $class('First Class', '4.50', '5.00'),
                ],
            ],
            self::POLYTECHNIC_4_POINT => ['name' => 'Nigerian Polytechnic 4-point', 'max_grade_point' => '4', ...$common,
                'bands' => [
                    $band('F', '0', '39', '0', 'Fail'),
                    $band('E', '40', '44', '2.00', 'Pass'),
                    $band('D', '45', '49', '2.25', 'Below average'),
                    $band('CD', '50', '54', '2.50', 'Fairly average'),
                    $band('C', '55', '59', '2.75', 'Average'),
                    $band('BC', '60', '64', '3.00', 'Above average'),
                    $band('B', '65', '69', '3.25', 'Good'),
                    $band('AB', '70', '74', '3.50', 'Very good'),
                    $band('A', '75', '100', '4.00', 'Excellent'),
                ],
                'classification_bands' => [
                    $class('Pass', '2.00', '2.49'),
                    $class('Lower Credit', '2.50', '2.99'),
                    $class('Upper Credit', '3.00', '3.49'),
                    $class('Distinction', '3.50', '4.00'),
                ],
            ],
        ];
    }
}
