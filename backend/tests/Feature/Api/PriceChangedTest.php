<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Services\OfferService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

final class PriceChangedTest extends ApiTestCase
{
    public function test_a_stale_total_is_refused_with_a_fresh_quote_and_nothing_is_written(): void
    {
        Queue::fake();
        app(OfferService::class)->updatePrice(6, 12_900); // BookNook raises Clean Code after the quote

        $this->apiPost('/api/orders', self::goldenCart() + ['expected_total_agorot' => 41_906], ['Idempotency-Key' => 'price-changed-key-01'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'PRICE_CHANGED')
            ->assertJsonPath('error.details.quote.lines.2.unit_price_agorot', 12_900)
            ->assertJsonPath('error.details.quote.totals.total_agorot', 43_616);

        $this->assertSame(0, DB::table('orders')->count());
        Queue::assertNothingPushed();
    }

    public function test_the_customer_can_confirm_the_new_total_with_the_same_key(): void
    {
        Queue::fake();
        app(OfferService::class)->updatePrice(6, 12_900);
        $this->apiPost('/api/orders', self::goldenCart() + ['expected_total_agorot' => 41_906], ['Idempotency-Key' => 'price-changed-key-02'])->assertStatus(409);

        $this->apiPost('/api/orders', self::goldenCart() + ['expected_total_agorot' => 43_616], ['Idempotency-Key' => 'price-changed-key-02'])
            ->assertCreated()
            ->assertJsonPath('total_agorot', 43_616);
    }

    public function test_the_order_is_priced_from_sql_server_even_when_the_cache_is_stale(): void
    {
        Queue::fake();
        app(OfferService::class)->forProducts(range(1, 7));
        DB::table('vendor_products')->where('id', 2)->update(['price_agorot' => 9_000]); // bypasses OfferService

        $this->apiPost('/api/cart/quote', self::goldenCart())->assertJsonPath('totals.total_agorot', 41_906);
        $this->apiPost('/api/orders', self::goldenCart() + ['expected_total_agorot' => 41_906], ['Idempotency-Key' => 'price-changed-key-03'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'PRICE_CHANGED');
    }
}
