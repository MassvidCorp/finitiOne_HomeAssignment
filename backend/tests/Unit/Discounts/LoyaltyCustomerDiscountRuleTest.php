<?php

declare(strict_types=1);

namespace Tests\Unit\Discounts;

use App\Discounts\LoyaltyCustomerDiscountRule;
use App\Enums\LoyaltyTier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\PricingFixtures as F;

final class LoyaltyCustomerDiscountRuleTest extends TestCase
{
    /** @return array<string, array{LoyaltyTier, ?int}> */
    public static function tiers(): array
    {
        return ['gold' => [LoyaltyTier::Gold, 500], 'silver' => [LoyaltyTier::Silver, 300], 'none gets nothing' => [LoyaltyTier::None, null]];
    }

    #[DataProvider('tiers')]
    public function test_each_tier_gets_its_configured_discount(LoyaltyTier $tier, ?int $expectedBasisPoints): void
    {
        $rule = new LoyaltyCustomerDiscountRule();
        $compiled = $rule->compile([
            F::row(4, 'loyalty', 500, tier: LoyaltyTier::Gold),
            F::row(5, 'loyalty', 300, tier: LoyaltyTier::Silver),
        ]);

        $this->assertSame($expectedBasisPoints, $rule->apply(F::line(), F::customer($tier), $compiled)?->basisPoints);
    }

    public function test_it_discounts_what_the_earlier_rules_left(): void
    {
        $rule = new LoyaltyCustomerDiscountRule();
        $compiled = $rule->compile([F::row(4, 'loyalty', 500, tier: LoyaltyTier::Gold)]);

        $discount = $rule->apply(F::line(quantity: 5, priceAgorot: 2_990, remainingAgorot: 14_202), F::customer(LoyaltyTier::Gold), $compiled);

        $this->assertSame(710, $discount?->amountAgorot); // 710.1 rounds down
    }
}
