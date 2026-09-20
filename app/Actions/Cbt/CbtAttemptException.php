<?php

namespace App\Actions\Cbt;

use DomainException;

/**
 * A refusal in the student CBT flow. The code is what the browser reacts to
 * (e.g. "session_taken" locks the screen, "attempt_expired" shows the time-up
 * page); the status is the HTTP status it is sent with.
 */
class CbtAttemptException extends DomainException
{
    /**
     * @param  array<string, mixed>  $context  extra details for the browser
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 409,
        public readonly array $context = [],
    ) {
        parent::__construct($message);
    }

    /**
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        return ['code' => $this->errorCode, 'message' => $this->getMessage()] + $this->context;
    }
}
