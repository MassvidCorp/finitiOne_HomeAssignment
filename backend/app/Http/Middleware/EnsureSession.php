<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\Http\RequestRejected;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sign-in, sign-up and sign-out change the session, so they need one. Sanctum starts a session
 * only for requests from a stateful origin (the SPA); anything else is refused here instead of
 * failing inside the controller.
 */
final class EnsureSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            throw RequestRejected::sessionRequired();
        }

        return $next($request);
    }
}
