<?php

declare(strict_types=1);

namespace App\Data;

/** One vendor's price for one product (a vendor_products row with its vendor). */
final readonly class Offer
{
    public function __construct(
        public int $vendorProductId,
        public int $vendorId,
        public string $vendorName,
        public string $vendorEmail,
        public int $priceAgorot,
    ) {}
}
