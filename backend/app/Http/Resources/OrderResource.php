<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Data\OrderItemView;
use App\Data\OrderView;
use App\Data\SubOrderView;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property-read OrderView $resource */
final class OrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    #[\Override]
    public function toArray(Request $request): array
    {
        $order = $this->resource;

        return [
            'id' => $order->id,
            'status' => $order->status->value,
            'currency' => $order->currency,
            'customer_id' => $order->customerId,
            'created_at' => $order->createdAt->format(DateTimeInterface::ATOM),
            'subtotal_agorot' => $order->subtotalAgorot,
            'discount_agorot' => $order->discountAgorot,
            'total_agorot' => $order->totalAgorot,
            'savings_agorot' => $order->savingsAgorot,
            'sub_orders' => array_map(static fn(SubOrderView $sub): array => [
                'id' => $sub->id,
                'vendor' => ['id' => $sub->vendorId, 'name' => $sub->vendorName],
                'status' => $sub->status->value,
                'subtotal_agorot' => $sub->subtotalAgorot,
                'discount_agorot' => $sub->discountAgorot,
                'total_agorot' => $sub->totalAgorot,
                'notified_at' => $sub->notifiedAt?->format(DateTimeInterface::ATOM),
                'items' => array_map(static fn(OrderItemView $item): array => [
                    'product_id' => $item->productId,
                    'product_name' => $item->productName,
                    'quantity' => $item->quantity,
                    'unit_price_agorot' => $item->unitPriceAgorot,
                    'subtotal_agorot' => $item->subtotalAgorot,
                    'discounts' => array_map(QuoteResource::discount(...), $item->discounts),
                    'discount_agorot' => $item->discountAgorot,
                    'total_agorot' => $item->totalAgorot,
                    'savings_agorot' => $item->savingsAgorot,
                    'alternatives' => array_map(QuoteResource::alternative(...), $item->alternatives),
                ], $sub->items),
            ], $order->subOrders),
        ];
    }
}
