<?php

namespace App\Actions\Results;

use DomainException;

/**
 * Results can't be compiled yet; $problems says everything that stops them.
 */
class ResultsNotReady extends DomainException
{
    /**
     * @param  array<int, string>  $problems
     */
    public function __construct(public readonly array $problems)
    {
        parent::__construct('These results can\'t be compiled yet: '.implode(' ', $problems));
    }
}
