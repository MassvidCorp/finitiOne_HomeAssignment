<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use RuntimeException;

/** A typed business failure. bootstrap/app.php renders every subclass into the error envelope. */
abstract class DomainException extends RuntimeException
{
    /** Stable machine-readable code, e.g. PRODUCT_UNAVAILABLE (rules/api-contract.md). */
    abstract public function code(): string;

    abstract public function status(): int;

    /** @return array<string, mixed> */
    public function details(): array
    {
        return [];
    }
}
