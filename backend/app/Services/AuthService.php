<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\CustomerData;
use App\Exceptions\Domain\EmailTaken;
use App\Exceptions\Domain\InvalidCredentials;
use App\Exceptions\Domain\TooManyLoginAttempts;
use App\Models\Customer;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Sign-up, sign-in and sign-out on the session guard (decision 27). The session is passed in,
 * not read from the request, so the service stays out of the HTTP layer.
 */
final class AuthService
{
    public function __construct(
        private readonly CustomerService $customers,
    ) {}

    /** @throws EmailTaken */
    public function register(string $name, string $email, string $password, Session $session): CustomerData
    {
        $customer = $this->customers->register($name, $email, $password);
        Auth::guard('web')->login($customer);
        $session->regenerate(); // a new session id at the privilege change: no fixation

        return CustomerService::fromModel($customer);
    }

    /**
     * One query (the customer by email). Failures are counted per email + IP in Redis.
     *
     * @throws InvalidCredentials
     * @throws TooManyLoginAttempts
     */
    public function login(string $email, string $password, string $ip, Session $session): CustomerData
    {
        $throttleKey = 'login:' . hash('sha256', $email . '|' . $ip);
        if (RateLimiter::tooManyAttempts($throttleKey, config()->integer('marketplace.login.max_attempts'))) {
            throw new TooManyLoginAttempts(RateLimiter::availableIn($throttleKey));
        }

        $guard = Auth::guard('web');
        if (! $guard->attempt(['email' => $email, 'password' => $password])) {
            RateLimiter::hit($throttleKey, config()->integer('marketplace.login.decay_seconds'));
            throw new InvalidCredentials();
        }

        RateLimiter::clear($throttleKey);
        $session->regenerate();

        /** @var Customer $customer */
        $customer = $guard->user();

        return CustomerService::fromModel($customer);
    }

    public function logout(Session $session): void
    {
        Auth::guard('web')->logout();
        $session->invalidate();
        $session->regenerateToken();
    }

    /**
     * The signed-in customer, or null for a guest. The session holds only the id, so this is the
     * cached customer: no query when warm.
     *
     * @throws \App\Exceptions\Domain\CustomerNotFound
     */
    public function current(): ?CustomerData
    {
        $id = Auth::guard('web')->id();

        return $id === null ? null : $this->customers->get((int) $id);
    }
}
