<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Data\ProductPage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property-read ProductPage $resource */
final class ProductPageResource extends JsonResource
{
    /** @return array<string, mixed> */
    #[\Override]
    public function toArray(Request $request): array
    {
        return [
            'products' => ProductResource::collection($this->resource->products),
            'next_cursor' => $this->resource->nextCursor,
        ];
    }
}
