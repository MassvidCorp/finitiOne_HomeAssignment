<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Contracts\DiscountRuleInterface;
use App\Data\AppliedDiscount;
use App\Data\CustomerData;
use App\Data\PricingLine;

/** A rule the app has never heard of: takes a fixed amount off every line, before the others. */
final class FixedAmountRule implements DiscountRuleInterface
{
    public static int $amountAgorot = 100;

    public static int $discountRuleId = 4;

    #[\Override]
    public function key(): string
    {
        return 'test_fixed_amount';
    }

    #[\Override]
    public function priority(): int
    {
        return 5;
    }

    #[\Override]
    public function compile(array $rows): array
    {
        return [];
    }

    #[\Override]
    public function apply(PricingLine $line, CustomerData $customer, array $compiled): AppliedDiscount
    {
        return new AppliedDiscount(self::$discountRuleId, $this->key(), 'Fixed amount off', 0, self::$amountAgorot);
    }
}
