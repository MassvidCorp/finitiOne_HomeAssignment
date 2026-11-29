<?php

declare(strict_types=1);

namespace Tests\Feature\Pricing;

use App\Data\OfferAlternative;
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

    public function test_each_product_is_built_once_with_its_winner(): void
    {
        $products = app(OfferService::class)->forProducts([1, 2, 3, 7]);

        // Product 7's only offer is inactive.
        $this->assertSame([1 => 2, 2 => 3, 3 => 6], array_map(static fn(ProductOffers $p): int => $p->best->vendorProductId, $products));
        $this->assertInstanceOf(ProductOffers::class, Cache::get('v2:product:1'));
        $this->assertNull(Cache::get('v2:product:7'));
    }

    public function test_a_product_sold_by_many_vendors_counts_them_all_but_keeps_only_the_cheapest_four(): void
    {
        $now = now();
        $vendorIds = array_map(static fn(int $i): int => DB::table('vendors')->insertGetId(['name' => "Vendor {$i}", 'email' => "v{$i}@example.test", 'created_at' => $now, 'updated_at' => $now]), range(1, 40));
        DB::table('vendor_products')->insert(array_map(static fn(int $vendorId): array => ['vendor_id' => $vendorId, 'product_id' => 1, 'price_agorot' => 20_000, 'created_at' => $now, 'updated_at' => $now], $vendorIds));

        $mouse = app(OfferService::class)->forProducts([1])[1];

        $this->assertSame([44, 2], [$mouse->offerCount, $mouse->best->vendorId]);
        $this->assertSame([1, 4, 5], array_map(static fn(OfferAlternative $a): int => $a->vendorId, $mouse->alternatives));
    }

    public function test_cache_misses_cost_one_query_and_are_then_served_from_the_cache(): void
    {
        $offers = app(OfferService::class);

        $this->assertQueryCount(1, static fn() => $offers->forProducts([1, 2, 3]));
        $this->assertQueryCount(0, static fn() => $offers->forProducts([3, 1, 2]));
        $this->assertQueryCount(1, static fn() => $offers->forProducts([1, 2, 3], fresh: true));
    }

    public function test_a_price_change_rebuilds_the_product_entry_in_place(): void
    {
        $offers = app(OfferService::class);
        $offers->forProducts([1]);

        // TechZone's mouse drops below MegaStore's 8490, so the winner changes.
        $this->assertQueryCount(2, static fn() => $offers->updatePrice(1, 8_000));

        $this->assertSame('8000', DB::table('vendor_products')->where('id', 1)->value('price_agorot'));
        $this->assertSame(1, $this->assertQueryCount(0, static fn() => $offers->forProducts([1]))[1]->best->vendorProductId);
    }

    public function test_an_unknown_offer_or_a_non_positive_price_is_rejected(): void
    {
        $offers = app(OfferService::class);

        $this->assertThrows(static fn() => $offers->updatePrice(999, 100), InvalidArgumentException::class);
        $this->assertThrows(static fn() => $offers->updatePrice(1, 0), InvalidArgumentException::class);
    }
}
