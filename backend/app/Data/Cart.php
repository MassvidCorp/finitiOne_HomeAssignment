<?php

declare(strict_types=1);

namespace App\Data;

final readonly class Cart
{
    /**
     * @param non-empty-list<CartLine> $lines product ids are distinct (validated by CartRequest)
     */
    public function __construct(
        /** null for a guest: the quote prices at the standard tier, and an order needs a customer */
        public ?int $customerId,
        public array $lines,
    ) {}

    /** @return list<int> */
    public function productIds(): array
    {
        return array_map(static fn(CartLine $line): int => $line->productId, $this->lines);
    }

    /** sha256 of the canonical cart: customer id + lines sorted by product id (architecture §7.3). */
    public function fingerprint(): string
    {
        $lines = array_map(static fn(CartLine $line): array => [$line->productId, $line->quantity], $this->lines);
        sort($lines);

        return hash('sha256', json_encode(['customer_id' => $this->customerId, 'lines' => $lines], JSON_THROW_ON_ERROR));
    }
}
