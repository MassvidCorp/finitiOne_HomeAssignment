<?php

declare(strict_types=1);

namespace Tests\Feature\Pricing;

use App\Data\AppliedDiscount;
use App\Data\Cart;
use App\Data\CartLine;
use App\Data\PricedLine;
use App\Data\VendorGroup;
use App\Exceptions\Domain\CustomerNotFound;
use App\Exceptions\Domain\ProductUnavailable;
use App\Services\OfferService;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AssertsQueryCount;
use Tests\TestCase;

/** The engine on the seeded catalog: docs/architecture.md §6.4, to the agora. */
final class PricingServiceTest extends TestCase
{
    use AssertsQueryCount;
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_the_golden_cart_prices_to_the_agora(): void
    {
        $quote = app(PricingService::class)->quote(self::goldenCart());

        $this->assertSame(
            [
                // product, vendor, offer, subtotal, [rule => amount], discount, total
                [1, 'MegaStore', 2, 8_490, ['loyalty' => 425], 425, 8_065],
                [2, 'TechZone', 3, 14_950, ['quantity_threshold' => 748, 'loyalty' => 710], 1_458, 13_492],
                [3, 'BookNook', 6, 23_800, ['category' => 2_380, 'loyalty' => 1_071], 3_451, 20_349],
            ],
            array_map(static fn(PricedLine $l): array => [
                $l->productId, $l->offer->vendorName, $l->offer->vendorProductId, $l->subtotalAgorot,
                array_column(array_map(static fn(AppliedDiscount $d): array => [$d->ruleKey, $d->amountAgorot], $l->discounts), 1, 0),
                $l->discountAgorot, $l->totalAgorot,
            ], $quote->lines),
        );
        $this->assertSame([47_240, 5_334, 41_906], [$quote->subtotalAgorot, $quote->discountAgorot, $quote->totalAgorot]);
    }

    public function test_lines_are_grouped_into_one_preview_per_vendor_and_the_totals_reconcile(): void
    {
        $quote = app(PricingService::class)->quote(self::goldenCart());

        $this->assertSame(
            [['MegaStore', [1], 8_490, 425, 8_065], ['TechZone', [2], 14_950, 1_458, 13_492], ['BookNook', [3], 23_800, 3_451, 20_349]],
            array_map(static fn(VendorGroup $g): array => [
                $g->vendorName, array_map(static fn(PricedLine $l): int => $l->productId, $g->lines),
                $g->subtotalAgorot, $g->discountAgorot, $g->totalAgorot,
            ], $quote->vendors),
        );
        foreach ($quote->lines as $line) {
            $this->assertSame($line->offer->priceAgorot * $line->quantity, $line->subtotalAgorot);
            $this->assertSame($line->subtotalAgorot - array_sum(array_map(static fn(AppliedDiscount $d): int => $d->amountAgorot, $line->discounts)), $line->totalAgorot);
        }
        $this->assertSame($quote->totalAgorot, array_sum(array_map(static fn(VendorGroup $g): int => $g->totalAgorot, $quote->vendors)));
    }

    public function test_two_vendors_lines_land_in_one_group_each(): void
    {
        // Mouse and headphones are both cheapest at MegaStore; the cable goes to TechZone.
        $quote = app(PricingService::class)->quote(new Cart(3, [new CartLine(1, 1), new CartLine(2, 1), new CartLine(6, 1)]));

        $this->assertSame(['MegaStore' => [1, 6], 'TechZone' => [2]], array_combine(
            array_map(static fn(VendorGroup $g): string => $g->vendorName, $quote->vendors),
            array_map(static fn(VendorGroup $g): array => array_map(static fn(PricedLine $l): int => $l->productId, $g->lines), $quote->vendors),
        ));
    }

    public function test_a_customer_without_a_tier_gets_no_loyalty_discount(): void
    {
        $quote = app(PricingService::class)->quote(new Cart(3, [new CartLine(1, 1)]));

        $this->assertSame([], $quote->lines[0]->discounts);
        $this->assertSame(8_490, $quote->totalAgorot);
    }

    public function test_products_without_an_active_offer_are_unavailable(): void
    {
        try {
            app(PricingService::class)->quote(new Cart(1, [new CartLine(1, 1), new CartLine(7, 1), new CartLine(999, 1)]));
            $this->fail('Expected ProductUnavailable');
        } catch (ProductUnavailable $e) {
            $this->assertSame(['product_ids' => [7, 999]], $e->details());
        }
    }

    public function test_an_unknown_customer_is_rejected(): void
    {
        $this->expectException(CustomerNotFound::class);

        app(PricingService::class)->quote(new Cart(999, [new CartLine(1, 1)]));
    }

    public function test_a_warm_quote_runs_no_queries_and_an_authoritative_one_runs_one(): void
    {
        app(OfferService::class)->forProducts(range(1, 7));
        $pricing = app(PricingService::class);
        $pricing->quote(self::goldenCart()); // fills the customer and discount keys

        $this->assertQueryCount(0, static fn() => $pricing->quote(self::goldenCart()));
        $this->assertQueryCount(1, static fn() => $pricing->quote(self::goldenCart(), authoritative: true));
    }

    private static function goldenCart(): Cart
    {
        return new Cart(1, [new CartLine(1, 1), new CartLine(2, 5), new CartLine(3, 2)]);
    }
}
