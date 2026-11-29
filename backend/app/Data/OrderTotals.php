<?php

declare(strict_types=1);

namespace App\Data;

/** A customer's lifetime totals across every order. */
final readonly class OrderTotals
{
    public function __construct(
        public int $ordersCount,
        public int $spentAgorot,
        public int $discountAgorot,
        public int $savingsAgorot,
    ) {}
}
