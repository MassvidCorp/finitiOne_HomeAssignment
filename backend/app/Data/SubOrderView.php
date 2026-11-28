<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\SubOrderStatus;
use DateTimeImmutable;

final readonly class SubOrderView
{
    /**
     * @param list<OrderItemView> $items
     */
    public function __construct(
        public string $id,
        public int $vendorId,
        public string $vendorName,
        public SubOrderStatus $status,
        public int $subtotalAgorot,
        public int $discountAgorot,
        public int $totalAgorot,
        public ?DateTimeImmutable $notifiedAt,
        public array $items,
    ) {}
}
