<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\AssertsQueryCount;

final class OrderHistoryTest extends ApiTestCase
{
    use AssertsQueryCount;

    public function test_another_customers_order_is_not_found(): void
    {
        $id = $this->placeGolden('history-owner-key-0001');

        $this->signIn(2);

        $this->apiGet("/api/orders/{$id}")->assertNotFound()->assertJsonPath('error.code', 'ORDER_NOT_FOUND');
    }

    public function test_the_order_keeps_the_price_comparison_it_was_placed_with(): void
    {
        $id = $this->placeGolden('history-snapshot-key-01');
        // TechZone drops the mouse below today's winner: the placed order must not change.
        Artisan::call('offers:set-price', ['offer' => 1, 'agorot' => 7_990]);
        cache()->flush();

        $this->apiGet("/api/orders/{$id}")
            ->assertOk()
            ->assertJsonPath('savings_agorot', 2_500)
            ->assertJsonPath('sub_orders.0.items.0.savings_agorot', 500)
            ->assertJsonPath('sub_orders.0.items.0.alternatives.0', ['vendor' => ['id' => 1, 'name' => 'TechZone'], 'unit_price_agorot' => 8_990, 'extra_cost_agorot' => 500]);
    }

    public function test_my_orders_come_newest_first_a_page_at_a_time_with_lifetime_totals(): void
    {
        config(['marketplace.orders.page_size' => 2]);
        $first = $this->placeGolden('history-page-key-00001');
        $second = $this->place(['lines' => [['product_id' => 5, 'quantity' => 1]]], 13_594, 'history-page-key-00002');
        $third = $this->place(['lines' => [['product_id' => 4, 'quantity' => 1]]], 33_155, 'history-page-key-00003');
        $this->signIn(2);
        $this->place(['lines' => [['product_id' => 1, 'quantity' => 1]]], 8_235, 'history-page-key-other'); // not Dana's
        $this->signIn(1);

        $page = $this->apiGet('/api/me/orders')
            ->assertOk()
            ->assertJsonPath('orders.0.id', $third)
            ->assertJsonPath('orders.1.id', $second)
            ->assertJsonPath('orders.1.items', [['product_name' => 'The Pragmatic Programmer', 'quantity' => 1]])
            ->assertJsonPath('next_cursor', $second)
            ->assertJsonPath('summary', ['orders_count' => 3, 'spent_agorot' => 41_906 + 13_594 + 33_155, 'discount_agorot' => 5_334 + 2_306 + 1_745, 'savings_agorot' => 2_500 + 1_000 + 1_000]);

        $this->apiGet('/api/me/orders?cursor=' . $page->json('next_cursor'))
            ->assertOk()
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.id', $first)
            ->assertJsonPath('orders.0.vendor_count', 3)
            ->assertJsonPath('orders.0.items.0', ['product_name' => 'Wireless Mouse', 'quantity' => 1])
            ->assertJsonPath('next_cursor', null)
            ->assertJsonPath('summary', null);
    }

    public function test_the_status_rollup_counts_vendors_still_being_notified(): void
    {
        $id = $this->placeGolden('history-rollup-key-001');

        // The sync queue already notified every vendor; put one back to pending.
        DB::table('sub_orders')->where('order_id', $id)->where('vendor_id', 3)->update(['status' => 'pending', 'notified_at' => null]);

        $this->apiGet('/api/me/orders')
            ->assertJsonPath('orders.0.pending_count', 1)
            ->assertJsonPath('orders.0.failed_count', 0);
    }

    public function test_a_cursor_must_be_an_order_id(): void
    {
        $this->apiGet('/api/me/orders?cursor=not-a-ulid')->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_listing_costs_four_queries_for_any_page_size_and_three_on_later_pages(): void
    {
        $this->placeGolden('history-budget-key-001');
        $this->assertQueryCount(4, fn() => $this->apiGet('/api/me/orders')->assertOk());

        foreach (range(2, 10) as $i) {
            $this->place(['lines' => [['product_id' => 1, 'quantity' => 1]]], 8_065, "history-budget-key-{$i}x");
        }
        $this->assertQueryCount(4, fn() => $this->apiGet('/api/me/orders')->assertOk()->assertJsonCount(10, 'orders'));

        $this->place(['lines' => [['product_id' => 1, 'quantity' => 1]]], 8_065, 'history-budget-key-11x');
        $cursor = $this->apiGet('/api/me/orders')->json('next_cursor');
        $this->assertQueryCount(3, fn() => $this->apiGet("/api/me/orders?cursor={$cursor}")->assertOk()->assertJsonCount(1, 'orders'));
    }

    private function placeGolden(string $key): string
    {
        return $this->place(self::goldenCart(), 41_906, $key);
    }

    /** @param array{lines: list<array{product_id: int, quantity: int}>} $cart */
    private function place(array $cart, int $total, string $key): string
    {
        return (string) $this->apiPost('/api/orders', $cart + ['expected_total_agorot' => $total], ['Idempotency-Key' => $key])
            ->assertCreated()
            ->json('id');
    }
}
