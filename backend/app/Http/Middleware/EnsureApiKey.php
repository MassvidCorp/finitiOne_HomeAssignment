<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\Http\RequestRejected;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * X-Api-Key must match one of config('marketplace.api_keys'). The key identifies the client app; it is
 * not a user secret (rules/api-contract.md).
 */
final class EnsureApiKey
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! self::isKnownKey((string) $request->headers->get('X-Api-Key', ''))) {
            throw RequestRejected::unauthenticatedClient();
        }

        return $next($request);
    }

    /** Constant-time comparison against every configured key, so timing reveals nothing. */
    private static function isKnownKey(#[\SensitiveParameter] string $key): bool
    {
        $known = false;
        foreach (config()->array('marketplace.api_keys') as $candidate) {
            $known = (is_string($candidate) && $candidate !== '' && hash_equals($candidate, $key)) || $known;
        }

        return $known;
    }
}
