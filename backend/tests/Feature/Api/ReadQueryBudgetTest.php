<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Services\OfferService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\AssertsQueryCount;

/** rules/performance.md §1 for the read endpoints: budgets hold for 1 line and for 50. */
final class ReadQueryBudgetTest extends ApiTestCase
{
    use AssertsQueryCount;

    /** The same budget for a small catalog and for several pages of one, on the first page and a later one. */
    #[TestWith([0])]
    #[TestWith([60])]
    public function test_a_catalog_page_costs_two_queries_cold_and_at_most_one_warm(int $extraProducts): void
    {
        $this->addProducts($extraProducts);
        $first = '/api/products';
        $later = '/api/products?cursor=3';
        $search = '/api/products?search=mouse';

        $this->assertQueryCount(2, fn() => $this->apiGet($first)->assertOk());
        $this->assertQueryCount(0, fn() => $this->apiGet($first)->assertOk());
        $this->apiGet($later)->assertOk();
        $this->assertQueryCount(1, fn() => $this->apiGet($later)->assertOk());
        $this->assertQueryCount(1, fn() => $this->apiGet($search)->assertOk()->assertJsonCount(1, 'products'));
    }

    public function test_categories_cost_one_query_cold_and_nothing_warm(): void
    {
        $this->assertQueryCount(1, fn() => $this->apiGet('/api/categories')->assertOk());
        $this->assertQueryCount(0, fn() => $this->apiGet('/api/categories')->assertOk());
    }

    /** @return array<string, array{int}> */
    public static function cartSizes(): array
    {
        return ['1 line' => [1], '50 lines' => [50]];
    }

    #[DataProvider('cartSizes')]
    public function test_a_quote_costs_nothing_warm_and_at_most_two_queries_cold(int $lines): void
    {
        $cart = $this->cartOf($lines);
        app(OfferService::class)->forProducts(array_column($cart['lines'], 'product_id'));

        // Cold customer and discount keys (the products are warm): one query each.
        $this->assertQueryCount(2, fn() => $this->apiPost('/api/cart/quote', $cart)->assertOk());
        $this->assertQueryCount(0, fn() => $this->apiPost('/api/cart/quote', $cart)->assertOk());
    }

    #[DataProvider('cartSizes')]
    public function test_a_quote_on_a_fully_cold_cache_adds_one_query_for_all_products(int $lines): void
    {
        $cart = $this->cartOf($lines);
        Cache::flush();

        $this->assertQueryCount(3, fn() => $this->apiPost('/api/cart/quote', $cart)->assertOk());
    }

    /** @return array{lines: list<array{product_id: int, quantity: int}>} */
    private function cartOf(int $lines): array
    {
        $this->addProducts(max(0, $lines - 6));
        $ids = DB::table('vendor_products')->where('is_active', true)->distinct()->orderBy('product_id')->limit($lines)->pluck('product_id');

        return ['lines' => array_values($ids->map(static fn(mixed $id): array => ['product_id' => (int) $id, 'quantity' => 2])->all())];
    }

    private function addProducts(int $count): void
    {
        $now = now();
        for ($i = 1; $i <= $count; $i++) {
            $productId = DB::table('products')->insertGetId(['category_id' => 1 + $i % 2, 'sku' => "BUDGET-{$i}", 'name' => "Budget item {$i}", 'created_at' => $now, 'updated_at' => $now]);
            DB::table('vendor_products')->insert([
                ['vendor_id' => 1, 'product_id' => $productId, 'price_agorot' => 1_000 + $i, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
                ['vendor_id' => 2, 'product_id' => $productId, 'price_agorot' => 1_100 + $i, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }
    }
}
