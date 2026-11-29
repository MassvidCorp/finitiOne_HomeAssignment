<?php

declare(strict_types=1);

namespace Tests\Unit\Helpers;

use App\Data\OfferAlternative;
use App\Helpers\PriceComparison;
use PHPUnit\Framework\TestCase;
use Tests\Support\PricingFixtures;

final class PriceComparisonTest extends TestCase
{
    public function test_it_lists_the_cheapest_other_vendors_in_order_up_to_the_limit(): void
    {
        $best = PricingFixtures::offer(1, 1_000);
        $offers = [PricingFixtures::offer(4, 1_500), PricingFixtures::offer(3, 1_200), $best, PricingFixtures::offer(2, 1_200)];

        $perUnit = PriceComparison::perUnit($offers, $best, 2);

        $this->assertSame([[2, 200], [3, 200]], self::summary($perUnit));
    }

    public function test_the_extra_cost_and_the_saving_scale_with_the_quantity(): void
    {
        $best = PricingFixtures::offer(1, 1_000);
        $perUnit = PriceComparison::perUnit([$best, PricingFixtures::offer(2, 1_200)], $best, 3);

        $line = PriceComparison::forQuantity($perUnit, 5);

        $this->assertSame([[2, 1_000]], self::summary($line));
        $this->assertSame(1_000, PriceComparison::savings($line));
        $this->assertSame(0, PriceComparison::savings([]));
    }

    /**
     * @param list<OfferAlternative> $alternatives
     * @return list<array{int, int}> vendor id, extra cost
     */
    private static function summary(array $alternatives): array
    {
        return array_map(static fn(OfferAlternative $a): array => [$a->vendorId, $a->extraCostAgorot], $alternatives);
    }
}
