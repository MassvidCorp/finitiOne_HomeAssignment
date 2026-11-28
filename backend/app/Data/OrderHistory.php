<?php

declare(strict_types=1);

namespace App\Data;

/** One page of a customer's orders, newest first, with their lifetime totals. */
final readonly class OrderHistory
{
    /**
     * @param list<OrderSummary> $orders
     * @param string|null $nextCursor pass back as ?cursor= for the next page; null on the last
     */
    public function __construct(
        public array $orders,
        public ?string $nextCursor,
        public int $ordersCount,
        public int $spentAgorot,
        public int $discountAgorot,
        public int $savingsAgorot,
    ) {}
}
