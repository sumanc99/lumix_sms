<?php

namespace App\Actions;

use DomainException;

/**
 * The uploaded marks sheet cannot be imported; nothing was changed. Carries
 * what is wrong, so it can be shown to whoever uploaded it.
 */
class InvalidMarksSheet extends DomainException
{
    /**
     * @param  array<int, string>  $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(implode(' ', array_slice($errors, 0, 3)));
    }
}
