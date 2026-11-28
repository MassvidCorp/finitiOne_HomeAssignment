<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

final class IdempotencyTest extends ApiTestCase
{
    private const string KEY = 'idempotency-test-key-01';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    public function test_a_replay_returns_the_original_order_with_200_and_writes_nothing(): void
    {
        $first = $this->place(self::goldenCart(), 41_906)->assertCreated()->json('id');

        $this->place(self::goldenCart(), 41_906)->assertOk()->assertJsonPath('id', $first);
        $this->assertSame(1, DB::table('orders')->count());
        Queue::assertPushed(\App\Jobs\NotifyVendorJob::class, 3); // the replay dispatched nothing
    }

    public function test_the_same_key_with_a_different_cart_is_a_conflict(): void
    {
        $this->place(self::goldenCart(), 41_906)->assertCreated();

        $this->place(['lines' => [['product_id' => 1, 'quantity' => 2]]], 16_131)
            ->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_KEY_REUSED');
    }

    public function test_line_order_does_not_change_the_fingerprint(): void
    {
        $first = $this->place(self::goldenCart(), 41_906)->json('id');
        $reordered = self::goldenCart();
        $reordered['lines'] = array_reverse($reordered['lines']);

        $this->place($reordered, 41_906)->assertOk()->assertJsonPath('id', $first);
    }

    public function test_a_duplicate_that_misses_the_redis_key_is_resolved_by_the_unique_index(): void
    {
        // A concurrent twin: it reaches the insert without seeing the first request's Redis key.
        $first = $this->place(self::goldenCart(), 41_906)->json('id');
        Cache::forget('v1:idem:' . self::KEY);

        $this->place(self::goldenCart(), 41_906)->assertOk()->assertJsonPath('id', $first);
        $this->assertSame(1, DB::table('orders')->count());
    }

    public function test_a_duplicate_with_a_different_cart_that_misses_the_redis_key_is_still_a_conflict(): void
    {
        $this->place(self::goldenCart(), 41_906);
        Cache::forget('v1:idem:' . self::KEY);

        $this->place(['lines' => [['product_id' => 1, 'quantity' => 1]]], 8_065)
            ->assertStatus(409)->assertJsonPath('error.code', 'IDEMPOTENCY_KEY_REUSED');
    }

    /**
     * @param array<string, mixed> $cart
     * @return \Illuminate\Testing\TestResponse<\Illuminate\Http\JsonResponse>
     */
    private function place(array $cart, int $expectedTotal): \Illuminate\Testing\TestResponse
    {
        return $this->apiPost('/api/orders', $cart + ['expected_total_agorot' => $expectedTotal], ['Idempotency-Key' => self::KEY]);
    }
}
