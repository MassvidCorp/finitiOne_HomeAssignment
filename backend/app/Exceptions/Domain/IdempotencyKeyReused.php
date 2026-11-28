<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

final class IdempotencyKeyReused extends DomainException
{
    public function __construct()
    {
        parent::__construct('This Idempotency-Key was already used for a different cart.');
    }

    #[\Override]
    public function code(): string
    {
        return 'IDEMPOTENCY_KEY_REUSED';
    }

    #[\Override]
    public function status(): int
    {
        return 409;
    }
}
