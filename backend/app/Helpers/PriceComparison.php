<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Data\Offer;
use App\Data\OfferAlternative;
use App\Data\ProductOffers;

/**
 * The price comparison shown to the shopper: the other vendors of a product, cheapest first,
 * and the saving against the next-cheapest one (decision 28). Pure: everything arrives as arguments.
 */
final class PriceComparison
{
    /**
     * O(V log V) for V offers of one product.
     *
     * @return list<OfferAlternative> the cheapest $limit offers other than the chosen one
     */
    public static function alternatives(ProductOffers $product, int $quantity, int $limit): array
    {
        $others = array_values(array_filter(
            $product->offers,
            static fn(Offer $offer): bool => $offer->vendorProductId !== $product->best->vendorProductId,
        ));
        // Same order as LowestPriceStrategy: price, then vendor id, so the list is deterministic.
        usort($others, static fn(Offer $a, Offer $b): int => [$a->priceAgorot, $a->vendorId] <=> [$b->priceAgorot, $b->vendorId]);

        return array_map(static fn(Offer $offer): OfferAlternative => new OfferAlternative(
            vendorId: $offer->vendorId,
            vendorName: $offer->vendorName,
            unitPriceAgorot: $offer->priceAgorot,
            extraCostAgorot: ($offer->priceAgorot - $product->best->priceAgorot) * $quantity,
        ), array_slice($others, 0, $limit));
    }

    /**
     * What the shopper saved against the next-cheapest vendor. Never negative: a strategy that
     * picked a dearer offer would show the comparison, not a negative saving.
     *
     * @param list<OfferAlternative> $alternatives cheapest first
     */
    public static function savings(array $alternatives): int
    {
        return $alternatives === [] ? 0 : max(0, $alternatives[0]->extraCostAgorot);
    }
}
