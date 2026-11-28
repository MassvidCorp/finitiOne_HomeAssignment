<?php

declare(strict_types=1);

namespace App\Data;

final readonly class PlacedOrder
{
    /**
     * @param bool $created false when an idempotent replay returned an existing order
     */
    public function __construct(
        public OrderView $order,
        public bool $created,
    ) {}
}
