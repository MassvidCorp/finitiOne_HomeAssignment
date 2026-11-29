<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use App\Exceptions\Http\RequestRejected;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Routes that act for a customer (place an order, read orders). Sanctum's stateful middleware has
 * already started the session, checked the CSRF token and loaded the customer, so this adds no query.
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
