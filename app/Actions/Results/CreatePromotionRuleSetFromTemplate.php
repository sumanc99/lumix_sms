<?php

namespace App\Actions\Results;

use App\Models\PromotionRuleSet;
use App\Models\User;
use InvalidArgumentException;

/**
 * Copies a template into a school as a new, unconfirmed rule set, for the
 * school to check (and change) before confirming it.
 */
class CreatePromotionRuleSetFromTemplate
{
    public function __construct(private readonly SavePromotionRuleSet $save) {}

    /**
     * @throws InvalidArgumentException when the template is unknown
     */
    public function handle(int $schoolId, string $templateKey, User $user, ?string $name = null): PromotionRuleSet
    {
        $template = PromotionRuleSetTemplates::all()[$templateKey] ?? throw new InvalidArgumentException("Unknown promotion rule set template: {$templateKey}.");

        return $this->save->handle($schoolId, null, [
            ...$template,
            'name' => filled($name) ? $name : $template['name'],
            'template_key' => $templateKey,
        ], confirm: false, user: $user);
    }
}
