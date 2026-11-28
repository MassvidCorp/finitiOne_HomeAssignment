<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

final class MiddlewareTest extends ApiTestCase
{
    public function test_a_missing_or_wrong_api_key_is_rejected(): void
    {
        $this->getJson('/api/products')->assertStatus(401)->assertJsonPath('error.code', 'UNAUTHENTICATED_CLIENT');
        $this->getJson('/api/products', ['X-Api-Key' => 'nope'])->assertStatus(401);
    }

    public function test_a_non_json_accept_header_is_not_acceptable(): void
    {
        $this->get('/api/products', ['X-Api-Key' => self::API_KEY, 'Accept' => 'text/html'])
            ->assertStatus(406)
            ->assertJsonPath('error.code', 'NOT_ACCEPTABLE');
    }

    public function test_a_post_must_send_json(): void
    {
        $this->call('POST', '/api/cart/quote', [], [], [], [
            'HTTP_X_API_KEY' => self::API_KEY, 'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'text/plain',
        ], 'customer_id=1')->assertStatus(415)->assertJsonPath('error.code', 'UNSUPPORTED_MEDIA_TYPE');
    }

    public function test_a_malformed_json_body_is_a_bad_request(): void
    {
        $this->call('POST', '/api/cart/quote', [], [], [], [
            'HTTP_X_API_KEY' => self::API_KEY, 'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json',
        ], '{"customer_id": 1,')->assertStatus(400)->assertJsonPath('error.code', 'MALFORMED_JSON');
    }

    public function test_every_response_carries_a_request_id_and_echoes_a_valid_one(): void
    {
        $generated = $this->apiGet('/api/products')->assertOk()->headers->get('X-Request-Id');
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', (string) $generated);

        $this->getJson('/api/products', ['X-Api-Key' => self::API_KEY, 'X-Request-Id' => 'trace-abc-123'])
            ->assertHeader('X-Request-Id', 'trace-abc-123');
        $this->getJson('/api/nope', ['X-Request-Id' => 'trace-abc-456'])
            ->assertJsonPath('request_id', 'trace-abc-456');
    }

    public function test_an_unknown_route_or_order_id_is_a_json_404(): void
    {
        $this->apiGet('/api/nope')->assertStatus(404)->assertJsonPath('error.code', 'NOT_FOUND');
        $this->apiGet('/api/orders/not-a-ulid')->assertStatus(404)->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_the_rate_limit_answers_429_in_the_envelope(): void
    {
        config(['marketplace.rate_limit_per_minute' => 2]);
        $ip = '10.9.' . random_int(0, 255) . '.' . random_int(1, 254); // a fresh Redis counter

        $responses = array_map(fn(): int => $this->withServerVariables(['REMOTE_ADDR' => $ip])->apiGet('/api/products')->status(), range(1, 3));

        $this->assertSame([200, 200, 429], $responses);
        $this->withServerVariables(['REMOTE_ADDR' => $ip])->apiGet('/api/products')
            ->assertJsonPath('error.code', 'TOO_MANY_REQUESTS')
            ->assertHeader('Retry-After');
    }

    public function test_an_unexpected_error_never_leaks_details_when_debug_is_off(): void
    {
        config(['app.debug' => false, 'marketplace.currency' => null]); // config()->string() throws inside pricing

        $this->apiPost('/api/cart/quote', self::goldenCart())
            ->assertStatus(500)
            ->assertExactJsonStructure(['error' => ['code', 'message'], 'request_id'])
            ->assertJsonPath('error.code', 'INTERNAL_ERROR');
    }
}
