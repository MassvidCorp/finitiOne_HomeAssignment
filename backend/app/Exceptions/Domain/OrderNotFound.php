<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

final class OrderNotFound extends DomainException
{
    public function __construct(public readonly string $orderId)
    {
        parent::__construct('The order does not exist.');
    }

    #[\Override]
    public function code(): string
    {
        return 'ORDER_NOT_FOUND';
    }

    #[\Override]
    public function status(): int
    {
        return 404;
    }
}
