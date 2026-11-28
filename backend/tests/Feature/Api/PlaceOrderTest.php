<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

final class PlaceOrderTest extends ApiTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    public function test_a_three_vendor_cart_becomes_one_order_with_three_sub_orders(): void
    {
        $response = $this->placeGolden('order-test-key-0001')->assertCreated();

        $response->assertJsonPath('status', 'placed')
            ->assertJsonPath('customer_id', 1)
            ->assertJsonPath('subtotal_agorot', 47_240)
            ->assertJsonPath('discount_agorot', 5_334)
            ->assertJsonPath('total_agorot', 41_906)
            ->assertJsonCount(3, 'sub_orders')
            ->assertJsonPath('sub_orders.1.vendor', ['id' => 1, 'name' => 'TechZone'])
            ->assertJsonPath('sub_orders.1.status', 'pending')
            ->assertJsonPath('sub_orders.1.items.0.discounts.0.rule_key', 'quantity_threshold')
            ->assertJsonPath('sub_orders.1.items.0.total_agorot', 13_492);
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', (string) $response->json('id'));
    }

    public function test_each_sub_order_holds_only_its_vendors_lines_and_every_total_reconciles(): void
    {
        $orderId = (string) $this->placeGolden('order-test-key-0002')->json('id');

        $this->assertSame([[1, 'TechZone', [2]], [2, 'MegaStore', [1]], [3, 'BookNook', [3]]], DB::table('sub_orders')
            ->where('order_id', $orderId)->orderBy('vendor_id')->get()
            ->map(static fn(object $s): array => [(int) $s->vendor_id, $s->vendor_name, DB::table('order_items')
                ->where('sub_order_id', $s->id)->pluck('product_id')->map(static fn(mixed $id): int => (int) $id)->all()])
            ->all());

        // rules/money.md invariants, read back from SQL Server.
        $mismatches = DB::select(<<<'SQL'
            SELECT 'item' AS level, i.id FROM order_items i
              LEFT JOIN (SELECT order_item_id, SUM(amount_agorot) AS d FROM order_item_discounts GROUP BY order_item_id) x ON x.order_item_id = i.id
              WHERE i.subtotal_agorot <> i.unit_price_agorot * i.quantity OR i.total_agorot <> i.subtotal_agorot - COALESCE(x.d, 0)
            UNION ALL
            SELECT 'sub', s.id FROM sub_orders s JOIN order_items i ON i.sub_order_id = s.id GROUP BY s.id, s.total_agorot HAVING SUM(i.total_agorot) <> s.total_agorot
            UNION ALL
            SELECT 'order', o.id FROM orders o JOIN sub_orders s ON s.order_id = o.id GROUP BY o.id, o.total_agorot HAVING SUM(s.total_agorot) <> o.total_agorot
            SQL);
        $this->assertSame([], $mismatches);
        $this->assertSame(5, DB::table('order_item_discounts')->count());
    }

    public function test_the_price_is_snapshotted_so_a_later_change_never_alters_the_order(): void
    {
        $orderId = (string) $this->placeGolden('order-test-key-0003')->json('id');

        DB::table('vendor_products')->where('id', 2)->update(['price_agorot' => 1]);
        Cache::flush();

        $this->apiGet("/api/orders/{$orderId}")->assertOk()
            ->assertJsonPath('sub_orders.0.items.0.unit_price_agorot', 8_490)
            ->assertJsonPath('total_agorot', 41_906);
    }

    public function test_reading_an_order_back_returns_the_same_body_warm_and_cold(): void
    {
        $placed = $this->placeGolden('order-test-key-0004')->json();
        $id = $placed['id'];

        $this->apiGet("/api/orders/{$id}")->assertOk()->assertExactJson($placed);
        Cache::flush();
        $this->apiGet("/api/orders/{$id}")->assertOk()->assertExactJson($placed);
    }

    public function test_an_unknown_order_is_a_404(): void
    {
        $this->apiGet('/api/orders/01JDZ8R3ABCDEFGHJKMNPQRSTV')->assertNotFound()->assertJsonPath('error.code', 'ORDER_NOT_FOUND');
    }

    public function test_an_order_needs_an_idempotency_key(): void
    {
        $this->apiPost('/api/orders', self::goldenCart() + ['expected_total_agorot' => 41_906])
            ->assertStatus(400)->assertJsonPath('error.code', 'IDEMPOTENCY_KEY_REQUIRED');
        $this->placeGolden('too-short')->assertStatus(400);
        $this->assertSame(0, DB::table('orders')->count());
    }

    /** @return TestResponse<\Illuminate\Http\JsonResponse> */
    private function placeGolden(string $key): TestResponse
    {
        return $this->apiPost('/api/orders', self::goldenCart() + ['expected_total_agorot' => 41_906], ['Idempotency-Key' => $key]);
    }
}
