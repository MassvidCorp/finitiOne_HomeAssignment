<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\OrderStatus;
use DateTimeImmutable;

/** What v2:order:{id} holds, and what GET /orders/{id} returns. */
final readonly class OrderView
{
    /**
     * @param list<SubOrderView> $subOrders
     */
    public function __construct(
        public string $id,
        public OrderStatus $status,
        public string $currency,
        public int $customerId,
        public DateTimeImmutable $createdAt,
        public int $subtotalAgorot,
        public int $discountAgorot,
        public int $totalAgorot,
        public int $savingsAgorot,
        public array $subOrders,
    ) {}
}
