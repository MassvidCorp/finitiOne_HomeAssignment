<?php

declare(strict_types=1);

namespace App\Data;

final readonly class PricedLine
{
    /**
     * @param list<AppliedDiscount> $discounts in application order
     * @param list<OfferAlternative> $alternatives other vendors, cheapest first
     */
    public function __construct(
        public int $productId,
        public string $productName,
        public int $categoryId,
        public int $quantity,
        public Offer $offer,
        public int $subtotalAgorot,
        public array $discounts,
        public int $discountAgorot,
        public int $totalAgorot,
        public array $alternatives,
        public int $savingsAgorot,
    ) {}
}
