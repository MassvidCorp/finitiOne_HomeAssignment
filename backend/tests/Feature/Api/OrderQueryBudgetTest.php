<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Services\OfferService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AssertsQueryCount;

/** rules/performance.md §1 for the order endpoints: the same count for 1 line and for 50. */
final class OrderQueryBudgetTest extends ApiTestCase
{
    use AssertsQueryCount;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    /** @return array<string, array{int}> */
    public static function cartSizes(): array
    {
        return ['1 line' => [1], '50 lines' => [50]];
    }

    #[DataProvider('cartSizes')]
    public function test_placing_an_order_costs_six_queries_warm(int $lines): void
    {
        [$cart, $total] = $this->warmCartOf($lines);

        // 1 authoritative offer read + 4 inserts (order, sub-orders, items, discounts).
        $this->assertQueryCount(6, fn() => $this->apiPost('/api/orders', $cart + ['expected_total_agorot' => $total], ['Idempotency-Key' => "budget-order-key-{$lines}"])->assertCreated());
    }

    #[DataProvider('cartSizes')]
    public function test_a_replay_costs_one_query_for_the_order_read(int $lines): void
    {
        [$cart, $total] = $this->warmCartOf($lines);
        $this->apiPost('/api/orders', $cart + ['expected_total_agorot' => $total], ['Idempotency-Key' => "budget-replay-key-{$lines}"]);

        // Redis answers the key and the order view: nothing reaches SQL Server.
        $this->assertQueryCount(0, fn() => $this->apiPost('/api/orders', $cart + ['expected_total_agorot' => $total], ['Idempotency-Key' => "budget-replay-key-{$lines}"])->assertOk());
    }

    #[DataProvider('cartSizes')]
    public function test_reading_an_order_costs_nothing_warm_and_five_queries_cold(int $lines): void
    {
        [$cart, $total] = $this->warmCartOf($lines);
        $id = $this->apiPost('/api/orders', $cart + ['expected_total_agorot' => $total], ['Idempotency-Key' => "budget-read-key-{$lines}"])->json('id');

        $this->assertQueryCount(0, fn() => $this->apiGet("/api/orders/{$id}")->assertOk());
        Cache::forget("v2:order:{$id}");
        $this->assertQueryCount(5, fn() => $this->apiGet("/api/orders/{$id}")->assertOk());
    }

    /** @return array{array{lines: list<array{product_id: int, quantity: int}>}, int} */
    private function warmCartOf(int $lines): array
    {
        $now = now();
        foreach (range(1, max(0, $lines - 6)) as $i) {
            $productId = DB::table('products')->insertGetId(['category_id' => 1 + $i % 2, 'sku' => "ORD-BUDGET-{$i}", 'name' => "Budget item {$i}", 'created_at' => $now, 'updated_at' => $now]);
            DB::table('vendor_products')->insert(['vendor_id' => 1 + $i % 3, 'product_id' => $productId, 'price_agorot' => 1_000 + $i, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        app(OfferService::class)->warm();

        $ids = DB::table('vendor_products')->where('is_active', true)->distinct()->orderBy('product_id')->limit($lines)->pluck('product_id');
        $cart = ['lines' => array_values($ids->map(static fn(mixed $id): array => ['product_id' => (int) $id, 'quantity' => 5])->all())];

        // The quote fills the customer and discount keys, and gives the total to confirm.
        $total = (int) $this->apiPost('/api/cart/quote', $cart)->assertOk()->json('totals.total_agorot');

        return [$cart, $total];
    }
}
