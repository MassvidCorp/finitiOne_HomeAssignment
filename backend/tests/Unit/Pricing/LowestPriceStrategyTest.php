<?php

declare(strict_types=1);

namespace Tests\Unit\Pricing;

use App\Pricing\LowestPriceStrategy;
use PHPUnit\Framework\TestCase;
use Tests\Support\PricingFixtures as F;

final class LowestPriceStrategyTest extends TestCase
{
    public function test_cheapest_vendor_wins(): void
    {
        $winner = (new LowestPriceStrategy())->select([F::offer(1, 9_000), F::offer(2, 8_490), F::offer(3, 8_700)]);

        $this->assertSame(2, $winner->vendorId);
    }

    public function test_equal_prices_break_on_the_lower_vendor_id_in_any_order(): void
    {
        $strategy = new LowestPriceStrategy();

        $this->assertSame(1, $strategy->select([F::offer(3, 2_990), F::offer(1, 2_990), F::offer(2, 2_990)])->vendorId);
        $this->assertSame(1, $strategy->select([F::offer(1, 2_990), F::offer(3, 2_990)])->vendorId);
    }

    public function test_a_single_offer_wins(): void
    {
        $this->assertSame(7, (new LowestPriceStrategy())->select([F::offer(7, 100)])->vendorId);
    }
}
