<?php

declare(strict_types=1);

namespace App\Data;

/** The lines one vendor fulfils: the preview of one sub-order. */
final readonly class VendorGroup
{
    /**
     * @param non-empty-list<PricedLine> $lines
     */
    public function __construct(
        public int $vendorId,
        public string $vendorName,
        public string $vendorEmail,
        public array $lines,
        public int $subtotalAgorot,
        public int $discountAgorot,
        public int $totalAgorot,
    ) {}
}
