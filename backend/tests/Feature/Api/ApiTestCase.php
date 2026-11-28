<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** HTTP tests against the seeded catalog, sent the way the SPA sends them. */
abstract class ApiTestCase extends TestCase
{
    use RefreshDatabase;

    protected const string API_KEY = 'test-client-key';

    protected bool $seed = true;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.api_keys' => [self::API_KEY], 'marketplace.rate_limit_per_minute' => 10_000]);
        // Most tests shop as Dana (Gold), the customer of the worked example. Guest tests sign out.
        $this->signIn(1);
    }

    protected function signIn(int $customerId): void
    {
        $this->actingAs(Customer::query()->findOrFail($customerId), 'web');
    }

    protected function signOut(): void
    {
        app('auth')->forgetGuards();
    }

    /** @return TestResponse<\Illuminate\Http\JsonResponse> */
    protected function apiGet(string $uri): TestResponse
    {
        return $this->getJson($uri, ['X-Api-Key' => self::API_KEY]);
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     * @return TestResponse<\Illuminate\Http\JsonResponse>
     */
    protected function apiPost(string $uri, array $body, array $headers = []): TestResponse
    {
        return $this->postJson($uri, $body, ['X-Api-Key' => self::API_KEY] + $headers);
    }

    /** @return array{lines: list<array{product_id: int, quantity: int}>} */
    protected static function goldenCart(): array
    {
        return ['lines' => [
            ['product_id' => 1, 'quantity' => 1],
            ['product_id' => 2, 'quantity' => 5],
            ['product_id' => 3, 'quantity' => 2],
        ]];
    }
}
