<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\DiscountRuleInterface;
use App\Contracts\OfferSelectionStrategyInterface;
use App\Discounts\CategoryDiscountRule;
use App\Discounts\LoyaltyCustomerDiscountRule;
use App\Discounts\QuantityThresholdRule;
use App\Pricing\LowestPriceStrategy;
use App\Services\CustomerService;
use App\Services\DiscountConfigService;
use App\Services\OfferService;
use App\Services\PricingService;
use Illuminate\Support\ServiceProvider;

final class PricingServiceProvider extends ServiceProvider
{
    #[\Override]
    public function register(): void
    {
        // Adding a discount rule = one class + one line here (skill new-discount-rule).
        $this->app->tag([
            QuantityThresholdRule::class,
            CategoryDiscountRule::class,
            LoyaltyCustomerDiscountRule::class,
        ], DiscountRuleInterface::TAG);

        $this->app->when([PricingService::class, DiscountConfigService::class])
            ->needs('$rules')
            ->giveTagged(DiscountRuleInterface::TAG);

        $this->app->bind(OfferSelectionStrategyInterface::class, LowestPriceStrategy::class);

        // Stateless, so one instance per worker: PricingService sorts its rules once.
        $this->app->singleton(OfferService::class);
        $this->app->singleton(CustomerService::class);
        $this->app->singleton(DiscountConfigService::class);
        $this->app->singleton(PricingService::class);
    }
}
