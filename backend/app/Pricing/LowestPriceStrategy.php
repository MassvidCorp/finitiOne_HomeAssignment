<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Contracts\OfferSelectionStrategyInterface;
use App\Data\Offer;

/** Cheapest price wins; a tie goes to the lower vendor id so the choice is deterministic. */
final class LowestPriceStrategy implements OfferSelectionStrategyInterface
{
    #[\Override]
    public function select(array $offers): Offer
    {
        $best = $offers[0];
        foreach ($offers as $offer) {
            if ($offer->priceAgorot < $best->priceAgorot
                || ($offer->priceAgorot === $best->priceAgorot && $offer->vendorId < $best->vendorId)) {
                $best = $offer;
            }
        }

        return $best;
    }
}
