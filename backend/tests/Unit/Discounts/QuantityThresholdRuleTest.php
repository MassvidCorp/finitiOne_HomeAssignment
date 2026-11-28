<?php

declare(strict_types=1);

namespace Tests\Unit\Discounts;

use App\Discounts\QuantityThresholdRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\PricingFixtures as F;

final class QuantityThresholdRuleTest extends TestCase
{
    /** @return array<string, array{int, ?int}> quantity → basis points applied */
    public static function quantities(): array
    {
        return ['below the first tier' => [4, null], 'at the first tier' => [5, 500], 'between tiers' => [9, 500], 'at the second tier' => [10, 1_000], 'above' => [40, 1_000]];
    }

    #[DataProvider('quantities')]
    public function test_the_highest_reached_tier_applies(int $quantity, ?int $expectedBasisPoints): void
    {
        $rule = new QuantityThresholdRule();
        $compiled = $rule->compile([
            F::row(2, 'quantity_threshold', 1_000, minQuantity: 10),
            F::row(1, 'quantity_threshold', 500, minQuantity: 5),
        ]);

        $discount = $rule->apply(F::line(quantity: $quantity, priceAgorot: 1_000), F::customer(), $compiled);

        $this->assertSame($expectedBasisPoints, $discount?->basisPoints);
    }

    public function test_the_amount_is_taken_from_the_remaining_amount(): void
    {
        $rule = new QuantityThresholdRule();
        $compiled = $rule->compile([F::row(1, 'quantity_threshold', 500, minQuantity: 5)]);

        $discount = $rule->apply(F::line(quantity: 5, priceAgorot: 2_990, remainingAgorot: 14_950), F::customer(), $compiled);

        $this->assertNotNull($discount);
        $this->assertSame(748, $discount->amountAgorot); // 747.5 rounds up
        $this->assertSame(1, $discount->discountRuleId);
        $this->assertSame('quantity_threshold', $discount->ruleKey);
    }

    public function test_a_category_scoped_tier_applies_only_to_that_category_and_the_better_tier_wins(): void
    {
        $rule = new QuantityThresholdRule();
        $compiled = $rule->compile([
            F::row(1, 'quantity_threshold', 500, minQuantity: 5),
            F::row(2, 'quantity_threshold', 800, categoryId: 2, minQuantity: 5),
        ]);

        $this->assertSame(800, $rule->apply(F::line(quantity: 5, categoryId: 2), F::customer(), $compiled)?->basisPoints);
        $this->assertSame(500, $rule->apply(F::line(quantity: 5, categoryId: 1), F::customer(), $compiled)?->basisPoints);
    }

    public function test_no_rows_means_no_discount(): void
    {
        $rule = new QuantityThresholdRule();

        $this->assertNull($rule->apply(F::line(quantity: 100), F::customer(), $rule->compile([])));
    }
}
