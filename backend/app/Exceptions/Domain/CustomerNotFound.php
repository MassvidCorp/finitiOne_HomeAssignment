<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

final class CustomerNotFound extends DomainException
{
    public function __construct(public readonly int $customerId)
    {
        parent::__construct('The customer does not exist.');
    }

    #[\Override]
    public function code(): string
    {
        return 'CUSTOMER_NOT_FOUND';
    }

    #[\Override]
    public function status(): int
    {
        return 422;
    }

    #[\Override]
    public function details(): array
    {
        return ['customer_id' => $this->customerId];
    }
}
