<?php

declare(strict_types=1);

namespace App\Data;

/** One stored order_items row with its discounts, as the API returns it. */
final readonly class OrderItemView
{
    /**
     * @param list<AppliedDiscount> $discounts in application order
     * @param list<OfferAlternative> $alternatives the other vendors at order time, cheapest first
     */
    public function __construct(
        public string $id,
        public int $productId,
        public string $productName,
        public int $quantity,
        public int $unitPriceAgorot,
        public int $subtotalAgorot,
        public array $discounts,
        public int $discountAgorot,
        public int $totalAgorot,
        public int $savingsAgorot,
        public array $alternatives,
    ) {}
}
