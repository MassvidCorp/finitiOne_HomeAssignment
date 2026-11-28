<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\LoyaltyTier;

final readonly class CustomerData
{
    public function __construct(
        public int $id,
        public string $name,
        public LoyaltyTier $loyaltyTier,
    ) {}

    /** Who a guest's quote is priced for: no account, so no loyalty tier. */
    public static function guest(): self
    {
        return new self(id: 0, name: 'Guest', loyaltyTier: LoyaltyTier::None);
    }
}
