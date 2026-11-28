<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

final class ProductUnavailable extends DomainException
{
    /** @param non-empty-list<int> $productIds */
    public function __construct(public readonly array $productIds)
    {
        parent::__construct('Some products are not available from any vendor.');
    }

    #[\Override]
    public function code(): string
    {
        return 'PRODUCT_UNAVAILABLE';
    }

    #[\Override]
    public function status(): int
    {
        return 422;
    }

    #[\Override]
    public function details(): array
    {
        return ['product_ids' => $this->productIds];
    }
}
