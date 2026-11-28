<?php

declare(strict_types=1);

namespace App\Data;

/** Everything NotifyVendorJob needs, so the worker logs without a query. */
final readonly class SubOrderSnapshot
{
    public function __construct(
        public string $orderId,
        public string $subOrderId,
        public int $vendorId,
        public string $vendorName,
        public string $vendorEmail,
        public int $itemCount,
        public int $subtotalAgorot,
        public int $discountAgorot,
        public int $totalAgorot,
    ) {}
}
