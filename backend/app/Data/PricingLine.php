<?php

declare(strict_types=1);

namespace App\Data;

/** A rule's input: one cart line priced at its winning offer, with the amount still undiscounted. */
final readonly class PricingLine
{
    public function __construct(
        public ProductOffers $product,
        public Offer $offer,
        public int $quantity,
        public int $subtotalAgorot,
        public int $remainingAgorot,
    ) {}
}
