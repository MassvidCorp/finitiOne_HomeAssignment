<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Illuminate\Testing\Fluent\AssertableJson;

final class CatalogTest extends ApiTestCase
{
    public function test_products_list_the_buyable_catalog_with_each_best_offer(): void
    {
        $this->apiGet('/api/products')
            ->assertOk()
            ->assertJsonCount(6) // the laptop stand has no active offer
            ->assertJson(static fn(AssertableJson $json) => $json->first(static fn(AssertableJson $p) => $p
                ->where('id', 1)
                ->where('sku', 'EL-MOUSE-01')
                ->where('name', 'Wireless Mouse')
                ->where('category', ['id' => 1, 'name' => 'Electronics'])
                ->where('offer_count', 4)
                ->where('best_offer', ['vendor_product_id' => 2, 'vendor' => ['id' => 2, 'name' => 'MegaStore'], 'price_agorot' => 8_490])
                ->where('other_offers', [
                    ['vendor' => ['id' => 1, 'name' => 'TechZone'], 'unit_price_agorot' => 8_990, 'extra_cost_agorot' => 500],
                    ['vendor' => ['id' => 4, 'name' => 'PrimeDeals'], 'unit_price_agorot' => 9_290, 'extra_cost_agorot' => 800],
                    ['vendor' => ['id' => 5, 'name' => 'CityMarket'], 'unit_price_agorot' => 9_990, 'extra_cost_agorot' => 1_500],
                ])));
    }

}
