<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;

final class AuthTest extends ApiTestCase
{
    /** Requests from this origin get a session (Sanctum's stateful mode), like the SPA's. */
    private const array SPA = ['Origin' => 'http://localhost:5173'];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        config(['sanctum.stateful' => ['localhost:5173']]);
        $this->signOut();
    }

    public function test_registering_creates_a_standard_account_and_signs_it_in(): void
    {
        $this->apiPost('/api/auth/register', self::registration(), self::SPA)
            ->assertCreated()
            ->assertJsonPath('customer.name', 'Avi Ben-David')
            ->assertJsonPath('customer.loyalty_tier', 'none');

        $customer = Customer::query()->where('email', 'avi@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('secret-pass-1', $customer->getAuthPassword()));
        $this->apiGet('/api/auth/me')->assertExactJson(['customer' => ['id' => (int) $customer->id, 'name' => 'Avi Ben-David', 'loyalty_tier' => 'none']]);
    }

    public function test_an_email_can_only_be_registered_once_whatever_its_case(): void
    {
        $this->apiPost('/api/auth/register', ['email' => 'DANA@example.com'] + self::registration(), self::SPA)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'EMAIL_TAKEN');
    }

    /** @param array<string, string> $override */
    #[DataProvider('badRegistrations')]
    public function test_a_bad_registration_names_the_field(array $override, string $field): void
    {
        $this->apiPost('/api/auth/register', $override + self::registration(), self::SPA)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['fields' => [$field]]]]);
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function badRegistrations(): array
    {
        return [
            'a short password' => [['password' => 'abc1', 'password_confirmation' => 'abc1'], 'password'],
            'a password without a digit' => [['password' => 'only-letters', 'password_confirmation' => 'only-letters'], 'password'],
            'a mismatched confirmation' => [['password_confirmation' => 'something-else-1'], 'password'],
            'an invalid email' => [['email' => 'not-an-email'], 'email'],
            'a blank name' => [['name' => ''], 'name'],
        ];
    }

    public function test_a_demo_customer_signs_in_with_the_documented_password(): void
    {
        $this->apiPost('/api/auth/login', ['email' => 'Dana@Example.com', 'password' => DemoSeeder::DEMO_PASSWORD], self::SPA)
            ->assertOk()
            ->assertExactJson(['customer' => ['id' => 1, 'name' => 'Dana Levi', 'loyalty_tier' => 'gold']]);
    }

    /** @param array{email: string, password: string} $credentials */
    #[DataProvider('wrongCredentials')]
    public function test_wrong_credentials_get_one_message_that_reveals_nothing(array $credentials): void
    {
        $this->apiPost('/api/auth/login', $credentials, self::SPA)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'INVALID_CREDENTIALS')
            ->assertJsonPath('error.message', 'The email or password is incorrect.');
    }

    /** @return array<string, array{array{email: string, password: string}}> */
    public static function wrongCredentials(): array
    {
        return [
            'a wrong password' => [['email' => 'dana@example.com', 'password' => 'wrong-password']],
            'an unknown email' => [['email' => 'nobody@example.com', 'password' => 'whatever-1']],
        ];
    }

    public function test_repeated_failures_lock_the_email_out_even_with_the_right_password(): void
    {
        foreach (range(1, 5) as $_) {
            $this->apiPost('/api/auth/login', ['email' => 'dana@example.com', 'password' => 'wrong-password'], self::SPA)->assertStatus(422);
        }

        $this->apiPost('/api/auth/login', ['email' => 'dana@example.com', 'password' => DemoSeeder::DEMO_PASSWORD], self::SPA)
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'TOO_MANY_LOGIN_ATTEMPTS')
            ->assertJsonPath('error.details.retry_after_seconds', fn(int $seconds): bool => $seconds > 0 && $seconds <= 60);
    }

    public function test_signing_out_ends_the_session(): void
    {
        $this->apiPost('/api/auth/login', ['email' => 'dana@example.com', 'password' => DemoSeeder::DEMO_PASSWORD], self::SPA)->assertOk();

        $this->apiPost('/api/auth/logout', [], self::SPA)->assertNoContent();

        $this->apiGet('/api/auth/me')->assertExactJson(['customer' => null]);
    }

    public function test_a_guest_is_nobody(): void
    {
        $this->apiGet('/api/auth/me')->assertOk()->assertExactJson(['customer' => null]);
    }

    public function test_signing_in_needs_a_browser_session(): void
    {
        // No SPA origin: a plain API client gets no session, so there is nothing to sign in to.
        $this->apiPost('/api/auth/login', ['email' => 'dana@example.com', 'password' => DemoSeeder::DEMO_PASSWORD])
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'SESSION_REQUIRED');
    }

    public function test_the_api_key_is_still_checked_before_anything_else(): void
    {
        $this->postJson('/api/auth/login', ['email' => 'dana@example.com', 'password' => DemoSeeder::DEMO_PASSWORD], self::SPA)
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'UNAUTHENTICATED_CLIENT');
    }

    /** @param 'GET'|'POST' $method */
    #[DataProvider('customerOnlyRoutes')]
    public function test_customer_routes_turn_a_guest_away(string $method, string $uri): void
    {
        $headers = ['X-Api-Key' => self::API_KEY, 'Idempotency-Key' => 'guest-attempt-key-0001'];
        $response = $method === 'GET'
            ? $this->getJson($uri, $headers)
            : $this->postJson($uri, self::goldenCart() + ['expected_total_agorot' => 41_906], $headers);

        $response->assertStatus(401)->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    /** @return array<string, array{string, string}> */
    public static function customerOnlyRoutes(): array
    {
        return [
            'place an order' => ['POST', '/api/orders'],
            'read an order' => ['GET', '/api/orders/01JDZ8R3ABCDEFGHJKMNPQRSTV'],
            'list my orders' => ['GET', '/api/me/orders'],
        ];
    }

    /** @return array{name: string, email: string, password: string, password_confirmation: string} */
    private static function registration(): array
    {
        return ['name' => 'Avi Ben-David', 'email' => 'avi@example.com', 'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1'];
    }
}
