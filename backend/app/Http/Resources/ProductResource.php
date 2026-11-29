<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Data\ProductOffers;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property-read ProductOffers $resource */
final class ProductResource extends JsonResource
{
    /** @return array<string, mixed> */
    #[\Override]
    public function toArray(Request $request): array
    {
        $product = $this->resource;

        return [
            'id' => $product->productId,
            'sku' => $product->sku,
            'name' => $product->name,
            'category' => ['id' => $product->categoryId, 'name' => $product->categoryName],
            'offer_count' => $product->offerCount,
            'best_offer' => [
                'vendor_product_id' => $product->best->vendorProductId,
                'vendor' => ['id' => $product->best->vendorId, 'name' => $product->best->vendorName],
                'price_agorot' => $product->best->priceAgorot,
            ],
            'other_offers' => array_map(QuoteResource::alternative(...), $product->alternatives),
        ];
    }
}
