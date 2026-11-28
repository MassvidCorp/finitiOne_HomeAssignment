<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\DiscountRuleInterface;
use App\Data\AppliedDiscount;
use App\Data\Cart;
use App\Data\CustomerData;
use App\Data\PricedLine;
use App\Data\PricingLine;
use App\Data\ProductOffers;
use App\Data\Quote;
use App\Data\VendorGroup;
use App\Exceptions\Domain\CustomerNotFound;
use App\Exceptions\Domain\ProductUnavailable;
use App\Helpers\PriceComparison;

/** The engine: a cart in, a fully priced Quote out. Never names a concrete rule. */
final class PricingService
{
    /** @var list<DiscountRuleInterface> sorted by priority, once per worker */
    private readonly array $rules;

    /** @param iterable<DiscountRuleInterface> $rules the discount.rules tag */
    public function __construct(
        private readonly OfferService $offers,
        private readonly CustomerService $customers,
        private readonly DiscountConfigService $discountConfig,
        iterable $rules,
    ) {
        $sorted = [...$rules];
        usort($sorted, static fn(DiscountRuleInterface $a, DiscountRuleInterface $b): int => $a->priority() <=> $b->priority());
        $this->rules = $sorted;
    }

    /**
     * Cost: O(N·R) CPU for N lines and R rules, and zero queries on a warm cache.
     *
     * @param bool $authoritative read offers from SQL Server, not the cache (the order path)
     *
     * @throws ProductUnavailable
     * @throws CustomerNotFound
     */
    public function quote(Cart $cart, bool $authoritative = false): Quote
    {
        $customer = $cart->customerId === null ? null : $this->customers->get($cart->customerId);
        $compiled = $this->discountConfig->compiled();
        $products = $this->offers->forProducts($cart->productIds(), fresh: $authoritative);

        $missing = array_values(array_diff($cart->productIds(), array_keys($products)));
        if ($missing !== []) {
            throw new ProductUnavailable($missing);
        }

        $lines = [];
        foreach ($cart->lines as $cartLine) {
            $lines[] = $this->priceLine($products[$cartLine->productId], $cartLine->quantity, $customer ?? CustomerData::guest(), $compiled);
        }

        $vendors = self::groupByVendor($lines);

        return new Quote(
            currency: config()->string('marketplace.currency'),
            customer: $customer,
            lines: $lines,
            vendors: $vendors,
            subtotalAgorot: array_sum(array_map(static fn(VendorGroup $g): int => $g->subtotalAgorot, $vendors)),
            discountAgorot: array_sum(array_map(static fn(VendorGroup $g): int => $g->discountAgorot, $vendors)),
            totalAgorot: array_sum(array_map(static fn(VendorGroup $g): int => $g->totalAgorot, $vendors)),
            savingsAgorot: array_sum(array_map(static fn(PricedLine $l): int => $l->savingsAgorot, $lines)),
        );
    }

    /**
     * Rules apply in priority order, each to the amount the rules before it left (sequential
     * stacking). A discount never exceeds what remains, so a line total never goes below 0.
     *
     * @param array<string, array<array-key, mixed>> $compiled
     */
    private function priceLine(ProductOffers $product, int $quantity, CustomerData $customer, array $compiled): PricedLine
    {
        $offer = $product->best;
        $subtotal = $offer->priceAgorot * $quantity;
        $remaining = $subtotal;
        $discounts = [];

        foreach ($this->rules as $rule) {
            $line = new PricingLine($product, $offer, $quantity, $subtotal, $remaining);
            $discount = $rule->apply($line, $customer, $compiled[$rule->key()] ?? []);
            if ($discount === null) {
                continue;
            }

            $amount = min($discount->amountAgorot, $remaining);
            if ($amount <= 0) {
                continue;
            }
            if ($amount !== $discount->amountAgorot) {
                $discount = new AppliedDiscount($discount->discountRuleId, $discount->ruleKey, $discount->label, $discount->basisPoints, $amount);
            }

            $remaining -= $amount;
            $discounts[] = $discount;
        }

        $alternatives = PriceComparison::alternatives($product, $quantity, config()->integer('marketplace.comparison.max_alternatives'));

        return new PricedLine(
            productId: $product->productId,
            productName: $product->name,
            categoryId: $product->categoryId,
            quantity: $quantity,
            offer: $offer,
            subtotalAgorot: $subtotal,
            discounts: $discounts,
            discountAgorot: $subtotal - $remaining,
            totalAgorot: $remaining,
            alternatives: $alternatives,
            savingsAgorot: PriceComparison::savings($alternatives),
        );
    }

    /**
     * One pass, vendors in the order their first line appears in the cart.
     *
     * @param non-empty-list<PricedLine> $lines
     * @return non-empty-list<VendorGroup>
     */
    private static function groupByVendor(array $lines): array
    {
        $byVendor = [];
        foreach ($lines as $line) {
            $byVendor[$line->offer->vendorId][] = $line;
        }

        $groups = [];
        foreach ($byVendor as $vendorId => $vendorLines) {
            $first = $vendorLines[0]->offer;
            $groups[] = new VendorGroup(
                vendorId: $vendorId,
                vendorName: $first->vendorName,
                vendorEmail: $first->vendorEmail,
                lines: $vendorLines,
                subtotalAgorot: array_sum(array_map(static fn(PricedLine $l): int => $l->subtotalAgorot, $vendorLines)),
                discountAgorot: array_sum(array_map(static fn(PricedLine $l): int => $l->discountAgorot, $vendorLines)),
                totalAgorot: array_sum(array_map(static fn(PricedLine $l): int => $l->totalAgorot, $vendorLines)),
            );
        }

        return $groups;
    }
}
