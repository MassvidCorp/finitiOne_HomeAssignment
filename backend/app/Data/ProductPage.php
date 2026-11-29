<?php

declare(strict_types=1);

namespace App\Data;

/** One page of the catalog, by product id. */
final readonly class ProductPage
{
    /**
     * @param list<ProductOffers> $products
     * @param int|null $nextCursor pass back as ?cursor= for the next page; null on the last
     */
    public function __construct(
        public array $products,
        public ?int $nextCursor,
    ) {}
}
