<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Contracts\DiscountRuleInterface;
use App\Contracts\OfferSelectionStrategyInterface;
use App\Contracts\VendorNotifierInterface;
use App\Discounts\CategoryDiscountRule;
use App\Discounts\LoyaltyCustomerDiscountRule;
use App\Discounts\QuantityThresholdRule;
use App\Notifiers\LogVendorNotifier;
use App\Pricing\LowestPriceStrategy;
use App\Services\AuthService;
use App\Services\CatalogService;
use App\Services\CustomerService;
use App\Services\DiscountConfigService;
use App\Services\OfferService;
use App\Services\OrderReadService;
use App\Services\OrderService;
use App\Services\PricingService;
use App\Services\VendorNotificationService;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Tests\TestCase;

/** The bindings in dependency-map.md §4 resolve, with no database. */
final class ContainerWiringTest extends TestCase
{
    public function test_the_discount_rules_tag_holds_the_three_rules(): void
    {
        $rules = [...app()->tagged(DiscountRuleInterface::TAG)];

        $this->assertSame(
            [QuantityThresholdRule::class, CategoryDiscountRule::class, LoyaltyCustomerDiscountRule::class],
            array_map(static fn(DiscountRuleInterface $rule): string => $rule::class, $rules),
        );
        $keys = array_map(static fn(DiscountRuleInterface $rule): string => $rule->key(), $rules);
        $this->assertSame($keys, array_unique($keys), 'Rule keys must be unique.');
    }

    public function test_pricing_receives_the_rules_sorted_by_priority(): void
    {
        $rules = (new ReflectionProperty(PricingService::class, 'rules'))->getValue(app(PricingService::class));
        $this->assertIsArray($rules);

        $this->assertSame(
            [10, 20, 30],
            array_map(static fn(DiscountRuleInterface $rule): int => $rule->priority(), $rules),
        );
    }

    public function test_discount_config_receives_every_rule_by_key(): void
    {
        $rules = (new ReflectionProperty(DiscountConfigService::class, 'rules'))->getValue(app(DiscountConfigService::class));
        $this->assertIsArray($rules);

        $this->assertSame(['quantity_threshold', 'category', 'loyalty'], array_keys($rules));
    }

    public function test_contracts_resolve_to_their_implementations(): void
    {
        $this->assertInstanceOf(LowestPriceStrategy::class, app(OfferSelectionStrategyInterface::class));
        $this->assertInstanceOf(LogVendorNotifier::class, app(VendorNotifierInterface::class));
    }

    /** @return array<string, array{class-string}> */
    public static function services(): array
    {
        $services = [OfferService::class, CatalogService::class, CustomerService::class, DiscountConfigService::class,
            PricingService::class, OrderReadService::class, OrderService::class, VendorNotificationService::class, AuthService::class];

        return array_combine(array_map(static fn(string $s): string => class_basename($s), $services), array_map(static fn(string $s): array => [$s], $services));
    }

    /** @param class-string $service */
    #[DataProvider('services')]
    public function test_service_resolves_as_a_singleton(string $service): void
    {
        $this->assertSame(app($service), app($service));
    }
}
