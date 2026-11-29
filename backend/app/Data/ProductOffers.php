<?php

declare(strict_types=1);

namespace App\Data;

/**
 * What v2:product:{id} holds: the product, its winner and the comparison, computed once. Its size
 * doesn't grow with the number of vendors.
 */
final readonly class ProductOffers
{
    /**
     * @param int $offerCount every active offer, including those not listed
     * @param list<OfferAlternative> $alternatives the other vendors for one unit, cheapest first
     */
    public function __construct(
        public int $productId,
        public string $sku,
        public string $name,
        public int $categoryId,
        public string $categoryName,
        public int $offerCount,
        public Offer $best,
        public array $alternatives,
    ) {}
}
