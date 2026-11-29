<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Illuminate\Testing\Fluent\AssertableJson;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

final class CatalogTest extends ApiTestCase
{
    public function test_products_list_the_buyable_catalog_with_each_best_offer(): void
    {
        $this->apiGet('/api/products')
            ->assertOk()
            ->assertJsonCount(6, 'products') // the laptop stand has no active offer
            ->assertJsonPath('next_cursor', null)
            ->assertJson(static fn(AssertableJson $json) => $json->has('products.0', static fn(AssertableJson $p) => $p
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
                ]))->etc());
    }


    public function test_paging_walks_every_product_once_in_order(): void
    {
        config(['marketplace.catalog.page_size' => 4]);

        $first = $this->apiGet('/api/products')->assertOk()->assertJsonPath('next_cursor', 4);
        $second = $this->apiGet('/api/products?cursor=4')->assertOk()->assertJsonPath('next_cursor', null);

        $this->assertSame([1, 2, 3, 4, 5, 6], [...self::ids($first), ...self::ids($second)]);
    }

    /** @return array<string, array{string, list<int>}> */
    public static function filters(): array
    {
        return [
            'a category' => ['category=2', [3, 5]],
            'a word, in any case' => ['search=MOUSE', [1]],
            'the start of a word inside the name' => ['search=mou', [1]],
            'every word must match' => ['search=clean mou', []],
            'words in any order' => ['search=code clean', [3]],
            'part of a SKU' => ['search=EL-KEYB', [4]],
            'a search inside a category' => ['category=2&search=mouse', []],
            'a product nobody sells' => ['search=stand', []],
            'wildcards are not special' => ['search=%25', []],
            'an unknown category' => ['category=999', []],
        ];
    }

    /** @param list<int> $expected */
    #[DataProvider('filters')]
    public function test_filters_run_on_the_server(string $query, array $expected): void
    {
        $this->assertSame($expected, self::ids($this->apiGet("/api/products?{$query}")->assertOk()));
    }

    #[TestWith(['cursor=0'])]
    #[TestWith(['cursor=abc'])]
    #[TestWith(['category=-1'])]
    #[TestWith(['search[]=x'])]
    public function test_bad_filters_are_rejected(string $query): void
    {
        $this->apiGet("/api/products?{$query}")->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_categories_are_listed_by_name(): void
    {
        $this->apiGet('/api/categories')->assertOk()->assertExactJson([['id' => 2, 'name' => 'Books'], ['id' => 1, 'name' => 'Electronics']]);
    }

    /**
     * @param TestResponse<\Illuminate\Http\JsonResponse> $response
     * @return list<int>
     */
    private static function ids(TestResponse $response): array
    {
        return array_column((array) $response->json('products'), 'id');
    }
}
