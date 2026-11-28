<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use App\Data\Quote;
use App\Http\Resources\QuoteResource;

/** The confirmed total no longer matches the current prices. Nothing was written. */
final class PriceChanged extends DomainException
{
    public function __construct(public readonly Quote $quote)
    {
        parent::__construct('Prices changed since the quote. Please review and confirm the new total.');
    }

    #[\Override]
    public function code(): string
    {
        return 'PRICE_CHANGED';
    }

    #[\Override]
    public function status(): int
    {
        return 409;
    }

    #[\Override]
    public function details(): array
    {
        return ['quote' => new QuoteResource($this->quote)];
    }
}
