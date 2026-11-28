<?php

declare(strict_types=1);

namespace App\Discounts;

use App\Data\CustomerData;
use App\Data\DiscountRuleRow;
use App\Data\PricingLine;

/** The customer's loyalty tier has a configured discount. */
final class LoyaltyCustomerDiscountRule extends AbstractPercentageRule
{
    public const string KEY = 'loyalty';

    #[\Override]
    public function key(): string
    {
        return self::KEY;
    }

    #[\Override]
    public function priority(): int
    {
        return 30;
    }

    /** @return array<string, DiscountRuleRow> tier value → its best row */
    #[\Override]
    public function compile(array $rows): array
    {
        $byTier = [];
        foreach ($rows as $row) {
            if ($row->loyaltyTier === null) {
                throw $this->misconfigured($row, 'loyalty_tier is required');
            }
            $byTier = self::keepBest($byTier, $row->loyaltyTier->value, $row);
        }

        return $byTier;
    }

    #[\Override]
    protected function match(PricingLine $line, CustomerData $customer, array $compiled): ?DiscountRuleRow
    {
        return $compiled[$customer->loyaltyTier->value] ?? null;
    }
}
