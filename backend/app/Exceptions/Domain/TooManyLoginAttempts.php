<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

final class TooManyLoginAttempts extends DomainException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct('Too many sign-in attempts. Try again in a minute.');
    }

    #[\Override]
    public function code(): string
    {
        return 'TOO_MANY_LOGIN_ATTEMPTS';
    }

    #[\Override]
    public function status(): int
    {
        return 429;
    }

    #[\Override]
    public function details(): array
    {
        return ['retry_after_seconds' => $this->retryAfterSeconds];
    }
}
