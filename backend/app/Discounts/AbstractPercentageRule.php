<?php

declare(strict_types=1);

namespace App\Discounts;

use App\Contracts\DiscountRuleInterface;
use App\Data\AppliedDiscount;
use App\Data\CustomerData;
use App\Data\DiscountRuleRow;
use App\Data\PricingLine;
use App\Exceptions\Domain\MisconfiguredDiscountRule;
use App\Helpers\Money;

/**
 * A rule that takes a percentage of the line's remaining amount. Subclasses only decide which
 * row matches; the money math lives here, once.
 */
abstract class AbstractPercentageRule implements DiscountRuleInterface
{
    /**
     * @param array<array-key, mixed> $compiled what compile() returned
     */
    abstract protected function match(PricingLine $line, CustomerData $customer, array $compiled): ?DiscountRuleRow;

    #[\Override]
    final public function apply(PricingLine $line, CustomerData $customer, array $compiled): ?AppliedDiscount
    {
        $row = $this->match($line, $customer, $compiled);
        if ($row === null) {
            return null;
        }

        $amount = Money::percentOf($line->remainingAgorot, $row->basisPoints);
        if ($amount === 0) {
            return null; // nothing left to discount: no zero-agora audit rows
        }

        return new AppliedDiscount(
            discountRuleId: $row->id,
            ruleKey: $this->key(),
            label: $row->label,
            basisPoints: $row->basisPoints,
            amountAgorot: $amount,
        );
    }

    /**
     * Keep the row with the most basis points per lookup key: when several rows match, the
     * customer gets the best one.
     *
     * @param array<array-key, DiscountRuleRow> $best
     * @return array<array-key, DiscountRuleRow>
     */
    protected static function keepBest(array $best, int|string $key, DiscountRuleRow $row): array
    {
        if (! isset($best[$key]) || $row->basisPoints > $best[$key]->basisPoints) {
            $best[$key] = $row;
        }

        return $best;
    }

    protected function misconfigured(DiscountRuleRow $row, string $problem): MisconfiguredDiscountRule
    {
        return new MisconfiguredDiscountRule($this->key(), $row->id, $problem);
    }
}
