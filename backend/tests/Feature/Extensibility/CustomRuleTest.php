<?php

declare(strict_types=1);

namespace Tests\Feature\Extensibility;

use App\Contracts\DiscountRuleInterface;
use App\Data\AppliedDiscount;
use App\Data\Cart;
use App\Data\CartLine;
use App\Services\DiscountConfigService;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FixedAmountRule;
use Tests\TestCase;

/** A new rule is one class plus one tag line: nothing in the pricing or order code changes. */
final class CustomRuleTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_a_rule_registered_only_in_the_container_is_applied_in_priority_order(): void
    {
        $pricing = $this->pricingWith(FixedAmountRule::class, amountAgorot: 1_000);

        $line = $pricing->quote(new Cart(1, [new CartLine(1, 1)]))->lines[0];

        // Priority 5 runs first; gold loyalty then takes 5% of what is left: 8490 − 1000 = 7490 → 375.
        $this->assertSame(['test_fixed_amount' => 1_000, 'loyalty' => 375], self::amounts($line->discounts));
        $this->assertSame(7_115, $line->totalAgorot);
    }

    public function test_a_discount_never_takes_a_line_below_zero(): void
    {
        $pricing = $this->pricingWith(FixedAmountRule::class, amountAgorot: 1_000_000);

        $line = $pricing->quote(new Cart(1, [new CartLine(1, 1)]))->lines[0];

        // Clamped to the 8490 that remained; loyalty then has nothing left and adds no row.
        $this->assertSame(['test_fixed_amount' => 8_490], self::amounts($line->discounts));
        $this->assertSame(0, $line->totalAgorot);
    }

    /** @param class-string<DiscountRuleInterface> $rule */
    private function pricingWith(string $rule, int $amountAgorot): PricingService
    {
        FixedAmountRule::$amountAgorot = $amountAgorot;
        $this->app->tag([$rule], DiscountRuleInterface::TAG);
        $this->app->forgetInstance(PricingService::class);
        $this->app->forgetInstance(DiscountConfigService::class);

        return app(PricingService::class);
    }

    /**
     * @param list<AppliedDiscount> $discounts
     * @return array<string, int>
     */
    private static function amounts(array $discounts): array
    {
        return array_column(array_map(static fn(AppliedDiscount $d): array => [$d->ruleKey, $d->amountAgorot], $discounts), 1, 0);
    }
}
