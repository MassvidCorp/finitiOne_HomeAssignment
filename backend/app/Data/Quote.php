<?php

declare(strict_types=1);

namespace App\Data;

final readonly class Quote
{
    /**
     * @param non-empty-list<PricedLine> $lines
     * @param non-empty-list<VendorGroup> $vendors
     */
    public function __construct(
        public string $currency,
        /** null for a guest, priced at the standard tier */
        public ?CustomerData $customer,
        public array $lines,
        public array $vendors,
        public int $subtotalAgorot,
        public int $discountAgorot,
        public int $totalAgorot,
        public int $savingsAgorot,
    ) {}
}
