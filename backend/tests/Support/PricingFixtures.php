<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Data\CustomerData;
use App\Data\DiscountRuleRow;
use App\Data\Offer;
use App\Data\PricingLine;
use App\Data\ProductOffers;
use App\Enums\LoyaltyTier;

/** Builds pricing DTOs for pure unit tests, with explicit prices. */
final class PricingFixtures
{
    public static function offer(int $vendorId, int $priceAgorot, ?int $vendorProductId = null): Offer
    {
        return new Offer($vendorProductId ?? $vendorId * 100, $vendorId, "Vendor {$vendorId}", "v{$vendorId}@example.test", $priceAgorot);
    }

    public static function product(int $categoryId = 1, int $priceAgorot = 10_000, int $productId = 1): ProductOffers
    {
        $offer = self::offer(1, $priceAgorot);

        return new ProductOffers($productId, "SKU-{$productId}", "Product {$productId}", $categoryId, "Category {$categoryId}", [$offer], $offer);
    }

    public static function line(int $quantity = 1, int $categoryId = 1, int $priceAgorot = 10_000, ?int $remainingAgorot = null): PricingLine
    {
        $product = self::product($categoryId, $priceAgorot);
        $subtotal = $priceAgorot * $quantity;

        return new PricingLine($product, $product->best, $quantity, $subtotal, $remainingAgorot ?? $subtotal);
    }

    public static function customer(LoyaltyTier $tier = LoyaltyTier::None): CustomerData
    {
        return new CustomerData(1, 'Test Customer', $tier);
    }

    public static function row(int $id, string $key, int $basisPoints, ?int $categoryId = null, ?int $minQuantity = null, ?LoyaltyTier $tier = null): DiscountRuleRow
    {
        return new DiscountRuleRow($id, $key, "Rule {$id}", $basisPoints, $categoryId, $minQuantity, $tier);
    }
}
