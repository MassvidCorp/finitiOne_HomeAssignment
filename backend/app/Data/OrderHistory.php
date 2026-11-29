<?php

declare(strict_types=1);

namespace App\Data;

/** One page of a customer's orders, newest first. */
final readonly class OrderHistory
{
    /**
     * @param list<OrderSummary> $orders
     * @param string|null $nextCursor pass back as ?cursor= for the next page; null on the last
     * @param OrderTotals|null $totals on the first page only: later pages don't need them again
     */
    public function __construct(
        public array $orders,
        public ?string $nextCursor,
        public ?OrderTotals $totals,
    ) {}
}
