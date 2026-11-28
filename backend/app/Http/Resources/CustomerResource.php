<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Data\CustomerData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property-read CustomerData $resource */
final class CustomerResource extends JsonResource
{
    /** @return array<string, mixed> */
    #[\Override]
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'name' => $this->resource->name,
            'loyalty_tier' => $this->resource->loyaltyTier->value,
        ];
    }
}
