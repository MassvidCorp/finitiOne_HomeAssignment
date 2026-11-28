<?php

declare(strict_types=1);

use App\Exceptions\ApiExceptionRenderer;
use App\Exceptions\Domain\DomainException;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnsureApiKey;
use App\Http\Middleware\EnsureJsonRequest;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Global, so even a 404 for an unknown route carries a request id.
        $middleware->prepend(AssignRequestId::class);
        // Order matters (rules/api-contract.md): JSON, API key, then the throttle.
        $middleware->api(prepend: [
            EnsureJsonRequest::class,
            EnsureApiKey::class,
        ]);
        $middleware->throttleApi('api', redis: true);
        // Requests from the SPA's origin get a session and CSRF checks (decision 27).
        $middleware->statefulApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // One envelope for every api/* error (rules/api-contract.md). Controllers never catch.
        $exceptions->render(new ApiExceptionRenderer());
        // A 4xx domain error is the client's mistake, not ours: keep it out of the error log.
        $exceptions->dontReportWhen(static fn(Throwable $e): bool => $e instanceof DomainException && $e->status() < 500);
    })->create();
