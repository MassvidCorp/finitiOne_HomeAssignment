<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\VendorNotifierInterface;
use App\Notifiers\LogVendorNotifier;
use App\Services\AuthService;
use App\Services\CatalogService;
use App\Services\OrderReadService;
use App\Services\OrderService;
use App\Services\VendorNotificationService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    #[\Override]
    public function register(): void
    {
        $this->app->bind(VendorNotifierInterface::class, LogVendorNotifier::class);

        $this->app->singleton(CatalogService::class);
        $this->app->singleton(OrderReadService::class);
        $this->app->singleton(OrderService::class);
        $this->app->singleton(VendorNotificationService::class);
        $this->app->singleton(AuthService::class);
    }

    public function boot(): void
    {
        // Lazy loading, silently discarded attributes and missing attributes all throw.
        Model::shouldBeStrict(! $this->app->isProduction());

        // The API's own envelope is defined in .claude/rules/api-contract.md.
        JsonResource::withoutWrapping();

        RateLimiter::for('api', static fn(Request $request): Limit => Limit::perMinute(
            config()->integer('marketplace.rate_limit_per_minute'),
        )->by($request->ip()));

        if ($this->app->isLocal()) {
            DB::whenQueryingForLongerThan(200, static function (Connection $connection): void {
                Log::warning('db.slow_request', ['total_ms' => $connection->totalQueryDuration()]);
            });
        }
    }
}
