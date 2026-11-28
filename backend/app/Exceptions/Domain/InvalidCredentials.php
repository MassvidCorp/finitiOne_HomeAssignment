<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

final class InvalidCredentials extends DomainException
{
    public function __construct()
    {
        // One message for an unknown email and a wrong password: no account enumeration.
        parent::__construct('The email or password is incorrect.');
    }

    #[\Override]
    public function code(): string
    {
        return 'INVALID_CREDENTIALS';
    }

    #[\Override]
    public function status(): int
    {
        return 422;
    }
}
