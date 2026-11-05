<?php

namespace App\Actions\Results\Engine;

/**
 * One promotion rule, frozen. Criteria are in their stored form, e.g.
 * ['min_cgpa' => '1.00']; empty means the rule matches everyone.
 */
final readonly class PromotionRuleSnapshot
{
    /**
     * @param  array<string, string>  $criteria
     */
    public function __construct(
        public string $outcome,
        public string $levelMovement,
        public ?string $setsAcademicStatus,
        public array $criteria,
    ) {}
}
