<?php

declare(strict_types=1);

namespace App\Data;

use DateTimeImmutable;

/** One row of a customer's order history. */
final readonly class OrderSummary
{
    /**
     * @param list<array{product_name: string, quantity: int}> $items in the order they were bought
     */
    public function __construct(
        public string $id,
        public DateTimeImmutable $createdAt,
        public int $subtotalAgorot,
        public int $discountAgorot,
        public int $totalAgorot,
        public int $savingsAgorot,
        public int $vendorCount,
        public int $pendingCount,
        public int $failedCount,
        public array $items,
    ) {}
}
