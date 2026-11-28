<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Data\AppliedDiscount;
use App\Data\OfferAlternative;
use App\Data\PricedLine;
use App\Data\Quote;
use App\Data\VendorGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property-read Quote $resource */
final class QuoteResource extends JsonResource
{
    /** @return array<string, mixed> */
    #[\Override]
    public function toArray(Request $request): array
    {
        $quote = $this->resource;

        return [
            'currency' => $quote->currency,
            'customer' => $quote->customer === null ? null : (new CustomerResource($quote->customer))->toArray($request),
            'lines' => array_map(self::line(...), $quote->lines),
            'vendors' => array_map(static fn(VendorGroup $group): array => [
                'vendor_id' => $group->vendorId,
                'vendor_name' => $group->vendorName,
                'product_ids' => array_map(static fn(PricedLine $line): int => $line->productId, $group->lines),
                'subtotal_agorot' => $group->subtotalAgorot,
                'discount_agorot' => $group->discountAgorot,
                'total_agorot' => $group->totalAgorot,
            ], $quote->vendors),
            'totals' => [
                'subtotal_agorot' => $quote->subtotalAgorot,
                'discount_agorot' => $quote->discountAgorot,
                'total_agorot' => $quote->totalAgorot,
                'savings_agorot' => $quote->savingsAgorot,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function line(PricedLine $line): array
    {
        return [
            'product_id' => $line->productId,
            'product_name' => $line->productName,
            'category_id' => $line->categoryId,
            'quantity' => $line->quantity,
            'vendor' => ['id' => $line->offer->vendorId, 'name' => $line->offer->vendorName],
            'vendor_product_id' => $line->offer->vendorProductId,
            'unit_price_agorot' => $line->offer->priceAgorot,
            'subtotal_agorot' => $line->subtotalAgorot,
            'discounts' => array_map(self::discount(...), $line->discounts),
            'discount_agorot' => $line->discountAgorot,
            'total_agorot' => $line->totalAgorot,
            'savings_agorot' => $line->savingsAgorot,
            'alternatives' => array_map(self::alternative(...), $line->alternatives),
        ];
    }

    /** @return array<string, mixed> */
    public static function alternative(OfferAlternative $alternative): array
    {
        return [
            'vendor' => ['id' => $alternative->vendorId, 'name' => $alternative->vendorName],
            'unit_price_agorot' => $alternative->unitPriceAgorot,
            'extra_cost_agorot' => $alternative->extraCostAgorot,
        ];
    }

    /** @return array<string, mixed> */
    public static function discount(AppliedDiscount $discount): array
    {
        return [
            'rule_key' => $discount->ruleKey,
            'label' => $discount->label,
            'basis_points' => $discount->basisPoints,
            'amount_agorot' => $discount->amountAgorot,
        ];
    }
}
