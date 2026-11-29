<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Data\OrderHistory;
use App\Data\OrderSummary;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property-read OrderHistory $resource */
final class OrderHistoryResource extends JsonResource
{
    /** @return array<string, mixed> */
    #[\Override]
    public function toArray(Request $request): array
    {
        $history = $this->resource;

        return [
            'orders' => array_map(static fn(OrderSummary $order): array => [
                'id' => $order->id,
                'created_at' => $order->createdAt->format(DateTimeInterface::ATOM),
                'subtotal_agorot' => $order->subtotalAgorot,
                'discount_agorot' => $order->discountAgorot,
                'total_agorot' => $order->totalAgorot,
                'savings_agorot' => $order->savingsAgorot,
                'vendor_count' => $order->vendorCount,
                'pending_count' => $order->pendingCount,
                'failed_count' => $order->failedCount,
                'items' => $order->items,
            ], $history->orders),
            'next_cursor' => $history->nextCursor,
            'summary' => $history->totals === null ? null : [
                'orders_count' => $history->totals->ordersCount,
                'spent_agorot' => $history->totals->spentAgorot,
                'discount_agorot' => $history->totals->discountAgorot,
                'savings_agorot' => $history->totals->savingsAgorot,
            ],
        ];
    }
}
