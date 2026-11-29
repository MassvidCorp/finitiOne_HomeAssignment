<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\AppliedDiscount;
use App\Data\OfferAlternative;
use App\Data\OrderHistory;
use App\Data\OrderItemView;
use App\Data\OrderSummary;
use App\Data\OrderTotals;
use App\Data\OrderView;
use App\Data\SubOrderView;
use App\Enums\SubOrderStatus;
use App\Exceptions\Domain\OrderNotFound;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemAlternative;
use App\Models\OrderItemDiscount;
use App\Models\SubOrder;
use DateTimeImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Reads orders, and owns v2:order:{id}. Never writes a table: OrderService does. */
final class OrderReadService
{
    /**
     * A customer's own order. Another customer's order is "not found", so order ids reveal nothing.
     *
     * @throws OrderNotFound
     */
    public function find(string $orderId, int $customerId): OrderView
    {
        $view = $this->get($orderId);
        if ($view->customerId !== $customerId) {
            throw new OrderNotFound($orderId);
        }

        return $view;
    }

    /**
     * Any order, with no ownership check: for other services, never for a controller.
     * Warm: no query. Cold: 5.
     *
     * @throws OrderNotFound
     */
    public function get(string $orderId): OrderView
    {
        return Cache::remember(self::orderKey($orderId), config()->integer('marketplace.cache_ttl.order'), fn(): OrderView => $this->load($orderId));
    }

    public function remember(OrderView $view): void
    {
        Cache::put(self::orderKey($view->id), $view, config()->integer('marketplace.cache_ttl.order'));
    }

    public function forget(string $orderId): void
    {
        Cache::forget(self::orderKey($orderId));
    }

    /**
     * A page of the customer's orders, newest first. Three queries for any page size (the page,
     * the sub-order rollup, the item names), plus the lifetime totals on the first page.
     */
    public function history(int $customerId, ?string $cursor): OrderHistory
    {
        $pageSize = config()->integer('marketplace.orders.page_size');

        $rows = DB::table('orders')
            ->where('customer_id', $customerId)
            ->when($cursor !== null, static fn($q) => $q->where('id', '<', $cursor))
            ->orderByDesc('id') // ULIDs sort by creation time; (customer_id, id) is the index
            ->limit($pageSize + 1)
            ->get(['id', 'created_at', 'subtotal_agorot', 'discount_agorot', 'total_agorot', 'savings_agorot'])
            ->all();
        $hasMore = count($rows) > $pageSize;
        $rows = array_slice($rows, 0, $pageSize);

        $ids = array_map(static fn(object $row): string => (string) $row->id, $rows);
        $rollup = $ids === [] ? [] : $this->subOrderRollup($ids);
        $items = $ids === [] ? [] : $this->itemNames($ids);

        $orders = [];
        foreach ($rows as $row) {
            /** @var object{id: string, created_at: string, subtotal_agorot: string, discount_agorot: string, total_agorot: string, savings_agorot: string} $row */
            [$vendors, $pending, $failed] = $rollup[$row->id] ?? [0, 0, 0];
            $orders[] = new OrderSummary(
                id: $row->id,
                createdAt: new DateTimeImmutable($row->created_at),
                subtotalAgorot: (int) $row->subtotal_agorot,
                discountAgorot: (int) $row->discount_agorot,
                totalAgorot: (int) $row->total_agorot,
                savingsAgorot: (int) $row->savings_agorot,
                vendorCount: $vendors,
                pendingCount: $pending,
                failedCount: $failed,
                items: $items[$row->id] ?? [],
            );
        }

        return new OrderHistory(
            orders: $orders,
            nextCursor: $hasMore && $orders !== [] ? $orders[count($orders) - 1]->id : null,
            totals: $cursor === null ? $this->lifetimeTotals($customerId) : null,
        );
    }

    private function lifetimeTotals(int $customerId): OrderTotals
    {
        /** @var object{orders: string, spent: string|null, discount: string|null, savings: string|null} $totals */
        $totals = DB::table('orders')
            ->where('customer_id', $customerId)
            ->selectRaw('COUNT(*) AS orders, SUM(total_agorot) AS spent, SUM(discount_agorot) AS discount, SUM(savings_agorot) AS savings')
            ->first();

        return new OrderTotals(
            ordersCount: (int) $totals->orders,
            spentAgorot: (int) $totals->spent,
            discountAgorot: (int) $totals->discount,
            savingsAgorot: (int) $totals->savings,
        );
    }

    /**
     * @param non-empty-list<string> $orderIds
     * @return array<string, array{int, int, int}> order id → vendors, pending, failed
     */
    private function subOrderRollup(array $orderIds): array
    {
        $rollup = [];
        foreach (DB::table('sub_orders')
            ->whereIn('order_id', $orderIds)
            ->groupBy('order_id')
            ->selectRaw('order_id, COUNT(*) AS vendors, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS pending, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS failed', [SubOrderStatus::Pending->value, SubOrderStatus::Failed->value])
            ->get() as $row) {
            /** @var object{order_id: string, vendors: string, pending: string, failed: string} $row */
            $rollup[$row->order_id] = [(int) $row->vendors, (int) $row->pending, (int) $row->failed];
        }

        return $rollup;
    }

    /**
     * @param non-empty-list<string> $orderIds
     * @return array<string, list<array{product_name: string, quantity: int}>> order id → its items
     */
    private function itemNames(array $orderIds): array
    {
        $items = [];
        foreach (DB::table('order_items')
            ->join('sub_orders', 'sub_orders.id', '=', 'order_items.sub_order_id')
            ->whereIn('sub_orders.order_id', $orderIds)
            ->orderBy('order_items.id')
            ->get(['sub_orders.order_id', 'order_items.product_name', 'order_items.quantity']) as $row) {
            /** @var object{order_id: string, product_name: string, quantity: string} $row */
            $items[$row->order_id][] = ['product_name' => $row->product_name, 'quantity' => (int) $row->quantity];
        }

        return $items;
    }

    /** Five queries: the order and its four child levels, eager-loaded. */
    private function load(string $orderId): OrderView
    {
        $order = Order::query()
            ->with([
                'subOrders' => static fn($q) => $q->orderBy('id'),
                'subOrders.items' => static fn($q) => $q->orderBy('id'),
                'subOrders.items.discounts' => static fn($q) => $q->orderBy('sequence'),
                'subOrders.items.alternatives' => static fn($q) => $q->orderBy('sequence'),
            ])
            ->find($orderId);
        if ($order === null) {
            throw new OrderNotFound($orderId);
        }

        return new OrderView(
            id: $order->id,
            status: $order->status,
            currency: $order->currency,
            customerId: (int) $order->customer_id,
            createdAt: DateTimeImmutable::createFromInterface($order->created_at),
            subtotalAgorot: $order->subtotal_agorot,
            discountAgorot: $order->discount_agorot,
            totalAgorot: $order->total_agorot,
            savingsAgorot: $order->savings_agorot,
            subOrders: array_values($order->subOrders->map(self::toSubOrderView(...))->all()),
        );
    }

    private static function toSubOrderView(SubOrder $subOrder): SubOrderView
    {
        return new SubOrderView(
            id: $subOrder->id,
            vendorId: (int) $subOrder->vendor_id,
            vendorName: $subOrder->vendor_name,
            status: $subOrder->status,
            subtotalAgorot: $subOrder->subtotal_agorot,
            discountAgorot: $subOrder->discount_agorot,
            totalAgorot: $subOrder->total_agorot,
            // Plain DateTimeImmutable: Carbon is not on the cache's serializable_classes list.
            notifiedAt: $subOrder->notified_at === null ? null : DateTimeImmutable::createFromInterface($subOrder->notified_at),
            items: array_values($subOrder->items->map(self::toItemView(...))->all()),
        );
    }

    private static function toItemView(OrderItem $item): OrderItemView
    {
        return new OrderItemView(
            id: $item->id,
            productId: (int) $item->product_id,
            productName: $item->product_name,
            quantity: $item->quantity,
            unitPriceAgorot: $item->unit_price_agorot,
            subtotalAgorot: $item->subtotal_agorot,
            discounts: array_values($item->discounts->map(static fn(OrderItemDiscount $discount): AppliedDiscount => new AppliedDiscount(
                (int) $discount->discount_rule_id,
                $discount->rule_key,
                $discount->label,
                $discount->basis_points,
                $discount->amount_agorot,
            ))->all()),
            discountAgorot: $item->discount_agorot,
            totalAgorot: $item->total_agorot,
            savingsAgorot: $item->savings_agorot,
            alternatives: array_values($item->alternatives->map(static fn(OrderItemAlternative $alternative): OfferAlternative => new OfferAlternative(
                vendorId: (int) $alternative->vendor_id,
                vendorName: $alternative->vendor_name,
                unitPriceAgorot: $alternative->unit_price_agorot,
                extraCostAgorot: $alternative->extra_cost_agorot,
            ))->all()),
        );
    }

    private static function orderKey(string $orderId): string
    {
        return "v2:order:{$orderId}";
    }
}
