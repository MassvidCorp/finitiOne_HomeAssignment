<?php

declare(strict_types=1);

namespace App\Data;

/** A complete order before it is saved: the rows to insert, the jobs to send and the view to return. */
final readonly class OrderDraft
{
    /**
     * @param array<string, mixed> $order
     * @param list<array<string, mixed>> $subOrders
     * @param list<array<string, mixed>> $items
     * @param list<array<string, mixed>> $discounts
     * @param list<array<string, mixed>> $alternatives
     * @param list<SubOrderSnapshot> $snapshots
     */
    public function __construct(
        public array $order,
        public array $subOrders,
        public array $items,
        public array $discounts,
        public array $alternatives,
        public array $snapshots,
        public OrderView $view,
    ) {}
}
