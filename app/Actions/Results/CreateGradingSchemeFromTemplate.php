<?php

namespace App\Actions\Results;

use App\Models\GradingScheme;
use App\Models\User;
use InvalidArgumentException;

/**
 * Copies a template into a school as a new, unconfirmed scheme, for the
 * school to check (and change) before confirming it.
 */
class CreateGradingSchemeFromTemplate
{
    public function __construct(private readonly SaveGradingScheme $save) {}

    /**
     * @throws InvalidArgumentException when the template is unknown
     */
    public function handle(int $schoolId, string $templateKey, User $user, ?string $name = null): GradingScheme
    {
        $template = GradingSchemeTemplates::all()[$templateKey] ?? throw new InvalidArgumentException("Unknown grading scheme template: {$templateKey}.");

        return $this->save->handle($schoolId, null, [
            ...$template,
            'name' => filled($name) ? $name : $template['name'],
            'template_key' => $templateKey,
        ], confirm: false, user: $user);
    }
}
