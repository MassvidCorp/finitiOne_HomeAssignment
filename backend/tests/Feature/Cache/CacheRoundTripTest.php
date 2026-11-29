<?php

declare(strict_types=1);

namespace Tests\Feature\Cache;

use App\Data\Cart;
use App\Data\CartLine;
use App\Services\CatalogService;
use App\Services\CustomerService;
use App\Services\DiscountConfigService;
use App\Services\OfferService;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every cached value survives serialization. The cache refuses to unserialize classes that are
 * not allow-listed in config/cache.php (serializable_classes), so a new DTO in the cache must be
 * listed there; this test fails until it is.
 */
final class CacheRoundTripTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_cached_catalog_customer_and_rules_read_back_as_real_objects(): void
    {
        app(OfferService::class)->forProducts([1]);
        app(CatalogService::class)->categories();
        app(CustomerService::class)->get(1);
        app(DiscountConfigService::class)->compiled();

        // Everything below now comes back out of the cache.
        $this->assertSame(8_490, app(OfferService::class)->forProducts([1])[1]->best->priceAgorot);
        $this->assertSame('Books', app(CatalogService::class)->categories()[0]->name);
        $this->assertSame('gold', app(CustomerService::class)->get(1)->loyaltyTier->value);
        $this->assertSame(
            41_906,
            app(PricingService::class)->quote(new Cart(1, [new CartLine(1, 1), new CartLine(2, 5), new CartLine(3, 2)]))->totalAgorot,
        );
    }
}
