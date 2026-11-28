<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use App\Exceptions\Http\RequestRejected;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Routes that act for a customer (place an order, read orders). It checks the session's customer
 * id only, not the customer row, so it costs no query; Sanctum's stateful middleware has
 * already started the session and checked the CSRF token.
 */
final class RequireCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('web')->id() === null) {
            throw RequestRejected::unauthenticated();
        }

        return $next($request);
    }
}
