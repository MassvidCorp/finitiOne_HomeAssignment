<?php

declare(strict_types=1);

namespace App\Data;

/** Another vendor's price for a line: what buying it there would have cost, before discounts. */
final readonly class OfferAlternative
{
    public function __construct(
        public int $vendorId,
        public string $vendorName,
        public int $unitPriceAgorot,
        /** (this unit price − the chosen unit price) × quantity */
        public int $extraCostAgorot,
    ) {}
}
