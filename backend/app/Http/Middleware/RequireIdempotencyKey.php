<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\Http\RequestRejected;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** POST /orders only: Idempotency-Key header, 16–64 chars of [A-Za-z0-9_-] (400). */
final class RequireIdempotencyKey
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (preg_match('/^[A-Za-z0-9_-]{16,64}$/', (string) $request->headers->get('Idempotency-Key', '')) !== 1) {
            throw RequestRejected::idempotencyKeyRequired();
        }

        return $next($request);
    }
}
