<?php

declare(strict_types=1);

namespace Tests\Feature\Pricing;

use App\Data\ProductOffers;
use App\Services\OfferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\Support\AssertsQueryCount;
use Tests\TestCase;

final class OfferServiceTest extends TestCase
{
    use AssertsQueryCount;
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_warm_builds_every_buyable_product_in_one_query(): void
    {
        $count = $this->assertQueryCount(1, static fn(): int => app(OfferService::class)->warm());

        $this->assertSame(6, $count); // product 7's only offer is inactive
        $this->assertSame([1, 2, 3, 4, 5, 6], array_map(static fn(ProductOffers $p): int => $p->productId, app(OfferService::class)->catalog()));
        $this->assertInstanceOf(ProductOffers::class, Cache::get('v1:product:1'));
        $this->assertNull(Cache::get('v1:product:7'));
    }

    public function test_the_winner_is_chosen_once_when_the_entry_is_built(): void
    {
        $products = app(OfferService::class)->forProducts([1, 2, 3]);

        $this->assertSame([1 => 2, 2 => 3, 3 => 6], array_map(static fn(ProductOffers $p): int => $p->best->vendorProductId, $products));
        $this->assertCount(4, $products[1]->offers);
    }

    public function test_cache_misses_cost_one_query_and_are_then_served_from_the_cache(): void
    {
        $offers = app(OfferService::class);

        $this->assertQueryCount(1, static fn() => $offers->forProducts([1, 2, 3]));
        $this->assertQueryCount(0, static fn() => $offers->forProducts([3, 1, 2]));
        $this->assertQueryCount(1, static fn() => $offers->forProducts([1, 2, 3], fresh: true));
    }

    public function test_a_price_change_rebuilds_the_product_and_catalog_entries_in_place(): void
    {
        $offers = app(OfferService::class);
        $offers->warm();

        // TechZone's mouse drops below MegaStore's 8490, so the winner changes.
        $this->assertQueryCount(2, static fn() => $offers->updatePrice(1, 8_000));

        $this->assertSame('8000', DB::table('vendor_products')->where('id', 1)->value('price_agorot'));
        $this->assertSame(1, $this->assertQueryCount(0, static fn() => $offers->forProducts([1]))[1]->best->vendorProductId);
        $mouse = array_values(array_filter($offers->catalog(), static fn(ProductOffers $p): bool => $p->productId === 1))[0];
        $this->assertSame(8_000, $mouse->best->priceAgorot);
        $this->assertCount(6, $offers->catalog());
    }

    public function test_an_unknown_offer_or_a_non_positive_price_is_rejected(): void
    {
        $offers = app(OfferService::class);

        $this->assertThrows(static fn() => $offers->updatePrice(999, 100), InvalidArgumentException::class);
        $this->assertThrows(static fn() => $offers->updatePrice(1, 0), InvalidArgumentException::class);
    }
}
