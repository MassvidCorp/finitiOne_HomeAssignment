<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Data\OrderDraft;
use App\Data\OrderItemView;
use App\Data\OrderView;
use App\Data\PricedLine;
use App\Data\Quote;
use App\Data\SubOrderSnapshot;
use App\Data\SubOrderView;
use App\Data\VendorGroup;
use App\Enums\OrderStatus;
use App\Enums\SubOrderStatus;
use App\Exceptions\Domain\TotalsMismatch;
use Closure;
use DateTimeImmutable;

/**
 * Turns a priced quote into a complete order: one sub-order per vendor. Pure: the clock and the
 * ids arrive as arguments. Ids exist before the inserts, so no insert has to read one back.
 */
final class OrderBuilder
{
    /**
     * One pass over the quote: O(lines + discounts + alternatives).
     *
     * @param Closure(): string $newId
     *
     * @throws TotalsMismatch
     */
    public static function build(Quote $quote, int $customerId, string $idempotencyKey, string $fingerprint, DateTimeImmutable $now, Closure $newId): OrderDraft
    {
        $orderId = $newId();
        $stamps = ['created_at' => $now, 'updated_at' => $now];

        $subOrders = $items = $discounts = $alternatives = $snapshots = $subOrderViews = [];
        foreach ($quote->vendors as $group) {
            $subOrderId = $newId();
            $itemViews = [];
            foreach ($group->lines as $line) {
                $itemId = $newId();
                $items[] = self::itemRow($itemId, $subOrderId, $line) + $stamps;
                array_push($discounts, ...self::discountRows($itemId, $line, $now));
                array_push($alternatives, ...self::alternativeRows($itemId, $line, $now));
                $itemViews[] = self::itemView($itemId, $line);
            }
            self::assertSums($group->totalAgorot, array_map(static fn(PricedLine $line): int => $line->totalAgorot, $group->lines), "vendor {$group->vendorId}");

            $subOrders[] = self::subOrderRow($subOrderId, $orderId, $group) + $stamps;
            $snapshots[] = self::snapshot($subOrderId, $orderId, $group);
            $subOrderViews[] = self::subOrderView($subOrderId, $group, $itemViews);
        }
        self::assertSums($quote->totalAgorot, array_map(static fn(VendorGroup $group): int => $group->totalAgorot, $quote->vendors), 'the order');

        return new OrderDraft(
            order: [
                'id' => $orderId,
                'customer_id' => $customerId,
                'idempotency_key' => $idempotencyKey,
                'request_fingerprint' => $fingerprint,
                'status' => OrderStatus::Placed->value,
                'currency' => $quote->currency,
                'subtotal_agorot' => $quote->subtotalAgorot,
                'discount_agorot' => $quote->discountAgorot,
                'total_agorot' => $quote->totalAgorot,
                'savings_agorot' => $quote->savingsAgorot,
            ] + $stamps,
            subOrders: $subOrders,
            items: $items,
            discounts: $discounts,
            alternatives: $alternatives,
            snapshots: $snapshots,
            view: new OrderView(
                id: $orderId,
                status: OrderStatus::Placed,
                currency: $quote->currency,
                customerId: $customerId,
                createdAt: $now,
                subtotalAgorot: $quote->subtotalAgorot,
                discountAgorot: $quote->discountAgorot,
                totalAgorot: $quote->totalAgorot,
                savingsAgorot: $quote->savingsAgorot,
                subOrders: $subOrderViews,
            ),
        );
    }

    /** @return array<string, mixed> */
    private static function subOrderRow(string $id, string $orderId, VendorGroup $group): array
    {
        return [
            'id' => $id,
            'order_id' => $orderId,
            'vendor_id' => $group->vendorId,
            'vendor_name' => $group->vendorName,
            'status' => SubOrderStatus::Pending->value,
            'notified_at' => null,
            'subtotal_agorot' => $group->subtotalAgorot,
            'discount_agorot' => $group->discountAgorot,
            'total_agorot' => $group->totalAgorot,
        ];
    }

    /** @return array<string, mixed> */
    private static function itemRow(string $id, string $subOrderId, PricedLine $line): array
    {
        return [
            'id' => $id,
            'sub_order_id' => $subOrderId,
            'product_id' => $line->productId,
            'vendor_product_id' => $line->offer->vendorProductId,
            'product_name' => $line->productName,
            'quantity' => $line->quantity,
            'unit_price_agorot' => $line->offer->priceAgorot,
            'subtotal_agorot' => $line->subtotalAgorot,
            'discount_agorot' => $line->discountAgorot,
            'total_agorot' => $line->totalAgorot,
            'savings_agorot' => $line->savingsAgorot,
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function discountRows(string $itemId, PricedLine $line, DateTimeImmutable $now): array
    {
        $rows = [];
        foreach ($line->discounts as $i => $discount) {
            $rows[] = [
                'order_item_id' => $itemId,
                'discount_rule_id' => $discount->discountRuleId,
                'rule_key' => $discount->ruleKey,
                'label' => $discount->label,
                'basis_points' => $discount->basisPoints,
                'amount_agorot' => $discount->amountAgorot,
                'sequence' => $i + 1,
                'created_at' => $now,
            ];
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private static function alternativeRows(string $itemId, PricedLine $line, DateTimeImmutable $now): array
    {
        $rows = [];
        foreach ($line->alternatives as $i => $alternative) {
            $rows[] = [
                'order_item_id' => $itemId,
                'vendor_id' => $alternative->vendorId,
                'vendor_name' => $alternative->vendorName,
                'unit_price_agorot' => $alternative->unitPriceAgorot,
                'extra_cost_agorot' => $alternative->extraCostAgorot,
                'sequence' => $i + 1,
                'created_at' => $now,
            ];
        }

        return $rows;
    }

    private static function snapshot(string $subOrderId, string $orderId, VendorGroup $group): SubOrderSnapshot
    {
        return new SubOrderSnapshot(
            orderId: $orderId,
            subOrderId: $subOrderId,
            vendorId: $group->vendorId,
            vendorName: $group->vendorName,
            vendorEmail: $group->vendorEmail,
            itemCount: count($group->lines),
            subtotalAgorot: $group->subtotalAgorot,
            discountAgorot: $group->discountAgorot,
            totalAgorot: $group->totalAgorot,
        );
    }

    /** @param list<OrderItemView> $items */
    private static function subOrderView(string $id, VendorGroup $group, array $items): SubOrderView
    {
        return new SubOrderView(
            id: $id,
            vendorId: $group->vendorId,
            vendorName: $group->vendorName,
            status: SubOrderStatus::Pending,
            subtotalAgorot: $group->subtotalAgorot,
            discountAgorot: $group->discountAgorot,
            totalAgorot: $group->totalAgorot,
            notifiedAt: null,
            items: $items,
        );
    }

    private static function itemView(string $id, PricedLine $line): OrderItemView
    {
        return new OrderItemView(
            id: $id,
            productId: $line->productId,
            productName: $line->productName,
            quantity: $line->quantity,
            unitPriceAgorot: $line->offer->priceAgorot,
            subtotalAgorot: $line->subtotalAgorot,
            discounts: $line->discounts,
            discountAgorot: $line->discountAgorot,
            totalAgorot: $line->totalAgorot,
            savingsAgorot: $line->savingsAgorot,
            alternatives: $line->alternatives,
        );
    }

    /**
     * rules/money.md: a sub-order is the sum of its lines, the order the sum of its sub-orders.
     *
     * @param list<int> $parts
     *
     * @throws TotalsMismatch
     */
    private static function assertSums(int $total, array $parts, string $what): void
    {
        if (array_sum($parts) !== $total) {
            throw new TotalsMismatch("Totals for {$what} do not reconcile: {$total} ≠ " . array_sum($parts) . '.');
        }
    }
}
