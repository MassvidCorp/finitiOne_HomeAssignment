<?php

declare(strict_types=1);

namespace App\Data;

final readonly class AppliedDiscount
{
    public function __construct(
        public int $discountRuleId,
        public string $ruleKey,
        public string $label,
        public int $basisPoints,
        public int $amountAgorot,
    ) {}
}
