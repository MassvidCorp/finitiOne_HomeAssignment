<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\Http\RequestRejected;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Accept must be JSON (406); a POST/PUT/PATCH must send a valid JSON body (415 / 400). */
final class EnsureJsonRequest
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->accepts(['application/json'])) {
            throw RequestRejected::notAcceptable();
        }

        if (in_array($request->getMethod(), ['POST', 'PUT', 'PATCH'], true)) {
            if (! $request->isJson()) {
                throw RequestRejected::unsupportedMediaType();
            }
            if (! json_validate($request->getContent())) {
                throw RequestRejected::malformedJson();
            }
        }

        return $next($request);
    }
}
