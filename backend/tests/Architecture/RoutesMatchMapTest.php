<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Http\Controllers\Api\CartQuoteController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnsureApiKey;
use App\Http\Middleware\EnsureJsonRequest;
use App\Http\Middleware\EnsureSession;
use App\Http\Middleware\RequireCustomer;
use App\Http\Middleware\RequireIdempotencyKey;
use Illuminate\Foundation\Http\Kernel;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/** The mounted routes and the api middleware chain equal dependency-map.md §5. */
final class RoutesMatchMapTest extends TestCase
{
    public function test_api_routes_are_exactly_the_mapped_entry_points(): void
    {
        $actual = [];
        foreach (Router::getRoutes()->getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/')) {
                $actual[] = $this->describe($route);
            }
        }
        sort($actual);

        $expected = [
            'GET api/auth/me → ' . AuthController::class . '@me',
            'GET api/categories → ' . CategoryController::class . '@index',
            'GET api/me/orders → ' . OrderController::class . '@index +' . RequireCustomer::class,
            'GET api/orders/{order} → ' . OrderController::class . '@show +' . RequireCustomer::class,
            'GET api/products → ' . ProductController::class . '@index',
            'POST api/auth/login → ' . AuthController::class . '@login +' . EnsureSession::class,
            'POST api/auth/logout → ' . AuthController::class . '@logout +' . EnsureSession::class,
            'POST api/auth/register → ' . AuthController::class . '@register +' . EnsureSession::class,
            'POST api/cart/quote → ' . CartQuoteController::class . '@store',
            'POST api/orders → ' . CheckoutController::class . '@store +' . RequireCustomer::class . ' +' . RequireIdempotencyKey::class,
        ];

        $this->assertSame($expected, $actual);
    }

    public function test_every_request_gets_a_request_id_first(): void
    {
        $this->assertSame(AssignRequestId::class, app(Kernel::class)->getGlobalMiddleware()[0]);
    }

    public function test_the_api_group_runs_the_contract_middleware_in_order(): void
    {
        $this->assertSame([
            EnsureJsonRequest::class,
            EnsureApiKey::class,
            // Only a request from the SPA's origin gets a session and a CSRF check (decision 27).
            EnsureFrontendRequestsAreStateful::class,
            'throttle:api',
            SubstituteBindings::class,
        ], app(Kernel::class)->getMiddlewareGroups()['api']);

        // The limiter counts in Redis, never in SQL Server.
        $this->assertSame(ThrottleRequestsWithRedis::class, app(Kernel::class)->getMiddlewareAliases()['throttle']);
    }

    public function test_order_ids_are_constrained_to_ulids(): void
    {
        $route = Router::getRoutes()->getByAction(OrderController::class . '@show');

        $this->assertNotNull($route);
        $this->assertArrayHasKey('order', $route->wheres);
    }

    private function describe(Route $route): string
    {
        $methods = array_values(array_diff($route->methods(), ['HEAD']));
        $extra = array_values(array_diff($route->gatherMiddleware(), ['api']));

        return implode('|', $methods) . ' ' . $route->uri() . ' → ' . $route->getActionName()
            . ($extra === [] ? '' : ' +' . implode(' +', $extra));
    }
}
