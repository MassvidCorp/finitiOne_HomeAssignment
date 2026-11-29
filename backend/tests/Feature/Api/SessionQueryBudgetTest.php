<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Closure;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Queue;
use Tests\Support\AssertsQueryCount;

/**
 * The signed-in budgets with a real session: the guest budget plus one. Sanctum's AuthenticateSession
 * loads the customer by primary key on each request, so that a changed password ends old sessions.
 * actingAs() keeps the customer in memory and hides that query, so these tests sign in for real.
 */
final class SessionQueryBudgetTest extends ApiTestCase
{
    use AssertsQueryCount;

    private const array SPA = ['Origin' => 'http://localhost:5173'];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        config(['sanctum.stateful' => ['localhost:5173']]);
        $this->signOut();
        $this->inNewRequest(1, fn() => $this->apiPost('/api/auth/login', ['email' => 'dana@example.com', 'password' => DemoSeeder::DEMO_PASSWORD], self::SPA)->assertOk());
    }

    public function test_the_current_customer_costs_two_queries_cold_and_one_warm(): void
    {
        $me = fn() => $this->spaGet('/api/auth/me')->assertJsonPath('customer.id', 1);

        $this->inNewRequest(2, $me);
        $this->inNewRequest(1, $me);
    }

    public function test_being_signed_in_adds_one_query_to_quotes_and_orders(): void
    {
        $cart = self::goldenCart();
        $this->apiPost('/api/cart/quote', $cart, self::SPA)->assertJsonPath('customer.id', 1);

        $this->inNewRequest(1, fn() => $this->apiPost('/api/cart/quote', $cart, self::SPA)->assertJsonPath('totals.total_agorot', 41_906));
        $id = $this->inNewRequest(7, fn() => $this->apiPost('/api/orders', $cart + ['expected_total_agorot' => 41_906], ['Idempotency-Key' => 'session-budget-key-1'] + self::SPA)->assertCreated())->json('id');
        $this->assertIsString($id);
        $this->inNewRequest(1, fn() => $this->spaGet("/api/orders/{$id}")->assertOk());
        $this->inNewRequest(5, fn() => $this->spaGet('/api/me/orders')->assertJsonCount(1, 'orders'));
    }

    public function test_signing_out_loads_the_customer_once(): void
    {
        $this->inNewRequest(1, fn() => $this->apiPost('/api/auth/logout', [], self::SPA)->assertNoContent());
        $this->inNewRequest(0, fn() => $this->spaGet('/api/auth/me')->assertExactJson(['customer' => null]));
    }

    /**
     * @template T
     *
     * @param Closure(): T $request
     * @return T
     */
    private function inNewRequest(int $queries, Closure $request): mixed
    {
        app('auth')->forgetGuards();

        return $this->assertQueryCount($queries, $request);
    }

    /** @return \Illuminate\Testing\TestResponse<\Illuminate\Http\JsonResponse> */
    private function spaGet(string $uri): \Illuminate\Testing\TestResponse
    {
        return $this->getJson($uri, ['X-Api-Key' => self::API_KEY] + self::SPA);
    }
}
