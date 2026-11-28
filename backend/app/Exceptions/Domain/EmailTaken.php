<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

final class EmailTaken extends DomainException
{
    public function __construct()
    {
        parent::__construct('An account with this email already exists.');
    }

    #[\Override]
    public function code(): string
    {
        return 'EMAIL_TAKEN';
    }

    #[\Override]
    public function status(): int
    {
        return 422;
    }
}
