<?php

declare(strict_types=1);

namespace App\Discounts;

use App\Data\CustomerData;
use App\Data\DiscountRuleRow;
use App\Data\PricingLine;

/** Line quantity at or above min_quantity, optionally scoped to a category. The highest tier wins. */
final class QuantityThresholdRule extends AbstractPercentageRule
{
    public const string KEY = 'quantity_threshold';

    private const string ALL_CATEGORIES = '*';

    #[\Override]
    public function key(): string
    {
        return self::KEY;
    }

    #[\Override]
    public function priority(): int
    {
        return 10;
    }

    /** @return array<int|string, list<DiscountRuleRow>> category id or '*' → tiers, most basis points first */
    #[\Override]
    public function compile(array $rows): array
    {
        $tiers = [];
        foreach ($rows as $row) {
            if ($row->minQuantity === null) {
                throw $this->misconfigured($row, 'min_quantity is required');
            }
            $tiers[$row->categoryId ?? self::ALL_CATEGORIES][] = $row;
        }
        foreach ($tiers as $scope => $list) {
            usort($list, static fn(DiscountRuleRow $a, DiscountRuleRow $b): int => $b->basisPoints <=> $a->basisPoints);
            $tiers[$scope] = $list;
        }

        return $tiers;
    }

    #[\Override]
    protected function match(PricingLine $line, CustomerData $customer, array $compiled): ?DiscountRuleRow
    {
        $best = null;
        // A handful of tiers per scope, sorted best first: the first one reached is that scope's best.
        foreach ([$line->product->categoryId, self::ALL_CATEGORIES] as $scope) {
            foreach ($compiled[$scope] ?? [] as $tier) {
                if ($line->quantity >= $tier->minQuantity) {
                    if ($best === null || $tier->basisPoints > $best->basisPoints) {
                        $best = $tier;
                    }
                    break;
                }
            }
        }

        return $best;
    }
}
