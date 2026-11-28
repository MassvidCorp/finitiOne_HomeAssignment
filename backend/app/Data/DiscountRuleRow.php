<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\LoyaltyTier;

/** One discount_rules row: the parameters of one configured rule instance. */
final readonly class DiscountRuleRow
{
    public function __construct(
        public int $id,
        public string $ruleKey,
        public string $label,
        public int $basisPoints,
        public ?int $categoryId,
        public ?int $minQuantity,
        public ?LoyaltyTier $loyaltyTier,
    ) {}
}
