<?php

declare(strict_types=1);

namespace App\Data;

/** What v1:product:{id} holds: the product, its active offers, and the winner chosen once. */
final readonly class ProductOffers
{
    /**
     * @param non-empty-list<Offer> $offers
     */
    public function __construct(
        public int $productId,
        public string $sku,
        public string $name,
        public int $categoryId,
        public string $categoryName,
        public array $offers,
        public Offer $best,
    ) {}
}
