<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Data\Offer;

interface OfferSelectionStrategyInterface
{
    /**
     * @param non-empty-list<Offer> $offers
     */
    public function select(array $offers): Offer;
}
