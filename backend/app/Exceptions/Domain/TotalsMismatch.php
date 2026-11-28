<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

/** A money invariant (rules/money.md) failed before commit: a bug, never a client error. */
final class TotalsMismatch extends DomainException
{
    #[\Override]
    public function code(): string
    {
        return 'INTERNAL_ERROR';
    }

    #[\Override]
    public function status(): int
    {
        return 500;
    }
}
