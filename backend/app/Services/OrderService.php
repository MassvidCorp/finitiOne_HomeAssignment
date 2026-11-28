<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\AppliedDiscount;
use App\Data\Cart;
use App\Data\OfferAlternative;
use App\Data\OrderHistory;
use App\Data\OrderItemView;
use App\Data\OrderSummary;
use App\Data\OrderView;
use App\Data\PlacedOrder;
use App\Data\PricedLine;
use App\Data\Quote;
use App\Data\SubOrderSnapshot;
use App\Data\SubOrderView;
use App\Enums\OrderStatus;
use App\Enums\SubOrderStatus;
use App\Exceptions\Domain\IdempotencyKeyReused;
use App\Exceptions\Domain\OrderNotFound;
use App\Exceptions\Domain\PriceChanged;
use App\Exceptions\Domain\TotalsMismatch;
use App\Jobs\NotifyVendorJob;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemAlternative;
use App\Models\OrderItemDiscount;
use App\Models\SubOrder;
use DateTimeImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Owns orders, sub_orders, order_items, order_item_discounts and v2:order:{id}, v1:idem:{key}.
 * The only writer of the order tree (architecture §7).
 */
final class OrderService
{
    /** SQL Server binds at most 2,100 parameters per statement; a discount row binds 8, an alternative 7. */
    private const int CHILD_ROWS_PER_INSERT = 250;

    public function __construct(
        private readonly PricingService $pricing,
    ) {}

    /**
     * Happy path, warm cache: 1 query for the offers + 5 inserts, for 1 line or 100.
     *
     * @throws PriceChanged
     * @throws IdempotencyKeyReused
     * @throws TotalsMismatch
     */
    public function place(Cart $cart, int $expectedTotalAgorot, string $idempotencyKey): PlacedOrder
    {
        $fingerprint = $cart->fingerprint();

        // 1. A retry of a request that already succeeded: answered from Redis, no query.
        $replay = Cache::get(self::idempotencyKey($idempotencyKey));
        if (is_array($replay) && is_string($replay['order_id'] ?? null) && is_string($replay['fingerprint'] ?? null)) {
            return $this->replay($replay['order_id'], $replay['fingerprint'], $fingerprint);
        }

        // 2. Price from SQL Server, never the cache: the charged price is the stored price.
        $quote = $this->pricing->quote($cart, authoritative: true);

        // 3. The customer never pays an amount they didn't confirm.
        if ($quote->totalAgorot !== $expectedTotalAgorot) {
            $existing = $this->findIdByKey($idempotencyKey);
            if ($existing !== null) {
                return $this->replay($existing['id'], $existing['fingerprint'], $fingerprint);
            }
            throw new PriceChanged($quote);
        }

        // 4. Every row, built in memory before the transaction opens.
        $order = $this->buildOrder($quote, $cart, $fingerprint, $idempotencyKey);

        // 5. The transaction holds only the inserts, so its locks last milliseconds.
        try {
            DB::transaction(function () use ($order): void {
                DB::table('orders')->insert($order['order']);
                DB::table('sub_orders')->insert($order['sub_orders']);
                DB::table('order_items')->insert($order['items']);
                foreach (array_chunk($order['discounts'], self::CHILD_ROWS_PER_INSERT) as $chunk) {
                    DB::table('order_item_discounts')->insert($chunk);
                }
                foreach (array_chunk($order['alternatives'], self::CHILD_ROWS_PER_INSERT) as $chunk) {
                    DB::table('order_item_alternatives')->insert($chunk);
                }
                foreach ($order['snapshots'] as $snapshot) {
                    NotifyVendorJob::dispatch($snapshot)->afterCommit(); // a rolled-back order notifies no one
                }
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $e) {
            // 7. A concurrent request with the same key committed first: the engine decided.
            if (! str_contains($e->getMessage(), 'orders_idempotency_key_unique')) {
                throw $e;
            }
            $winner = $this->findIdByKey($idempotencyKey) ?? throw $e;

            return $this->replay($winner['id'], $winner['fingerprint'], $fingerprint);
        }

        // 6. After commit: the order and the key are readable without a query.
        $view = $order['view'];
        Cache::put(self::orderKey($view->id), $view, config()->integer('marketplace.cache_ttl.order'));
        Cache::put(self::idempotencyKey($idempotencyKey), ['order_id' => $view->id, 'fingerprint' => $fingerprint], config()->integer('marketplace.cache_ttl.idempotency'));

        return new PlacedOrder($view, created: true);
    }

    /**
     * Warm: no query. Cold: 5 (the order and its four child levels, eager-loaded).
     * Another customer's order is "not found", so order ids reveal nothing.
     *
     * @throws OrderNotFound
     */
    public function find(string $orderId, int $customerId): OrderView
    {
        $view = $this->view($orderId);
        if ($view->customerId !== $customerId) {
            throw new OrderNotFound($orderId);
        }

        return $view;
    }

    /**
     * A page of the customer's orders, newest first. Four queries for any page size: the page,
     * the sub-order rollup, the item names and the lifetime totals.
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

        $rollup = $items = [];
        if ($ids !== []) {
            foreach (DB::table('sub_orders')
                ->whereIn('order_id', $ids)
                ->groupBy('order_id')
                ->selectRaw('order_id, COUNT(*) AS vendors, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS pending, SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS failed', [SubOrderStatus::Pending->value, SubOrderStatus::Failed->value])
                ->get() as $row) {
                /** @var object{order_id: string, vendors: string, pending: string, failed: string} $row */
                $rollup[$row->order_id] = [(int) $row->vendors, (int) $row->pending, (int) $row->failed];
            }
            foreach (DB::table('order_items')
                ->join('sub_orders', 'sub_orders.id', '=', 'order_items.sub_order_id')
                ->whereIn('sub_orders.order_id', $ids)
                ->orderBy('order_items.id')
                ->get(['sub_orders.order_id', 'order_items.product_name', 'order_items.quantity']) as $row) {
                /** @var object{order_id: string, product_name: string, quantity: string} $row */
                $items[$row->order_id][] = ['product_name' => $row->product_name, 'quantity' => (int) $row->quantity];
            }
        }

        /** @var object{orders: string, spent: string|null, discount: string|null, savings: string|null} $totals */
        $totals = DB::table('orders')
            ->where('customer_id', $customerId)
            ->selectRaw('COUNT(*) AS orders, SUM(total_agorot) AS spent, SUM(discount_agorot) AS discount, SUM(savings_agorot) AS savings')
            ->first();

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
            ordersCount: (int) $totals->orders,
            spentAgorot: (int) $totals->spent,
            discountAgorot: (int) $totals->discount,
            savingsAgorot: (int) $totals->savings,
        );
    }

    private function view(string $orderId): OrderView
    {
        return Cache::remember(self::orderKey($orderId), config()->integer('marketplace.cache_ttl.order'), fn(): OrderView => $this->load($orderId));
    }

    /** Guarded status transition (only from pending), then drop v2:order:{id}. One query. */
    public function markSubOrder(SubOrderSnapshot $subOrder, SubOrderStatus $to): void
    {
        $now = now();

        // The status guard makes a retried job a no-op.
        DB::table('sub_orders')
            ->where('id', $subOrder->subOrderId)
            ->where('status', SubOrderStatus::Pending->value)
            ->update([
                'status' => $to->value,
                'notified_at' => $to === SubOrderStatus::Notified ? $now : null,
                'updated_at' => $now,
            ]);

        Cache::forget(self::orderKey($subOrder->orderId));
    }

    private function replay(string $orderId, string $storedFingerprint, string $fingerprint): PlacedOrder
    {
        if (! hash_equals($storedFingerprint, $fingerprint)) {
            throw new IdempotencyKeyReused();
        }

        return new PlacedOrder($this->view($orderId), created: false);
    }

    /** @return array{id: string, fingerprint: string}|null */
    private function findIdByKey(string $idempotencyKey): ?array
    {
        $row = DB::table('orders')->where('idempotency_key', $idempotencyKey)->first(['id', 'request_fingerprint']);
        if ($row === null) {
            return null;
        }
        /** @var object{id: string, request_fingerprint: string} $row */

        return ['id' => $row->id, 'fingerprint' => $row->request_fingerprint];
    }

    /**
     * ULIDs are generated here, so no insert has to read back an id: one statement per table.
     *
     * @return array{order: array<string, mixed>, sub_orders: list<array<string, mixed>>, items: list<array<string, mixed>>, discounts: list<array<string, mixed>>, alternatives: list<array<string, mixed>>, snapshots: list<SubOrderSnapshot>, view: OrderView}
     *
     * @throws TotalsMismatch
     */
    private function buildOrder(Quote $quote, Cart $cart, string $fingerprint, string $idempotencyKey): array
    {
        // RequireCustomer guards the route, so a guest cart never reaches this point.
        $customerId = $cart->customerId ?? throw new LogicException('An order needs a signed-in customer.');
        $now = new DateTimeImmutable();
        $orderId = (string) Str::ulid();
        $money = static fn(int $subtotal, int $discount, int $total): array => ['subtotal_agorot' => $subtotal, 'discount_agorot' => $discount, 'total_agorot' => $total];
        $stamps = ['created_at' => $now, 'updated_at' => $now];

        $subOrders = $items = $discounts = $alternatives = $snapshots = $subViews = [];
        foreach ($quote->vendors as $group) {
            $subOrderId = (string) Str::ulid();
            $itemViews = [];
            foreach ($group->lines as $line) {
                $itemId = (string) Str::ulid();
                $items[] = ['id' => $itemId, 'sub_order_id' => $subOrderId, 'product_id' => $line->productId,
                    'vendor_product_id' => $line->offer->vendorProductId, 'product_name' => $line->productName,
                    'quantity' => $line->quantity, 'unit_price_agorot' => $line->offer->priceAgorot]
                    + $money($line->subtotalAgorot, $line->discountAgorot, $line->totalAgorot)
                    + ['savings_agorot' => $line->savingsAgorot] + $stamps;
                foreach ($line->discounts as $i => $discount) {
                    $discounts[] = ['order_item_id' => $itemId, 'discount_rule_id' => $discount->discountRuleId,
                        'rule_key' => $discount->ruleKey, 'label' => $discount->label, 'basis_points' => $discount->basisPoints,
                        'amount_agorot' => $discount->amountAgorot, 'sequence' => $i + 1, 'created_at' => $now];
                }
                foreach ($line->alternatives as $i => $alternative) {
                    $alternatives[] = ['order_item_id' => $itemId, 'vendor_id' => $alternative->vendorId,
                        'vendor_name' => $alternative->vendorName, 'unit_price_agorot' => $alternative->unitPriceAgorot,
                        'extra_cost_agorot' => $alternative->extraCostAgorot, 'sequence' => $i + 1, 'created_at' => $now];
                }
                $itemViews[] = self::itemView($itemId, $line);
            }

            self::assertSums($group->totalAgorot, array_map(static fn(PricedLine $l): int => $l->totalAgorot, $group->lines), "vendor {$group->vendorId}");

            $subOrders[] = ['id' => $subOrderId, 'order_id' => $orderId, 'vendor_id' => $group->vendorId,
                'vendor_name' => $group->vendorName, 'status' => SubOrderStatus::Pending->value, 'notified_at' => null]
                + $money($group->subtotalAgorot, $group->discountAgorot, $group->totalAgorot) + $stamps;
            $snapshots[] = new SubOrderSnapshot(
                $orderId,
                $subOrderId,
                $group->vendorId,
                $group->vendorName,
                $group->vendorEmail,
                count($group->lines),
                $group->subtotalAgorot,
                $group->discountAgorot,
                $group->totalAgorot,
            );
            $subViews[] = new SubOrderView(
                $subOrderId,
                $group->vendorId,
                $group->vendorName,
                SubOrderStatus::Pending,
                $group->subtotalAgorot,
                $group->discountAgorot,
                $group->totalAgorot,
                null,
                $itemViews,
            );
        }

        self::assertSums($quote->totalAgorot, array_map(static fn(array $s): int => $s['total_agorot'], $subOrders), 'the order');

        return [
            'order' => ['id' => $orderId, 'customer_id' => $customerId, 'idempotency_key' => $idempotencyKey,
                'request_fingerprint' => $fingerprint, 'status' => OrderStatus::Placed->value, 'currency' => $quote->currency]
                + $money($quote->subtotalAgorot, $quote->discountAgorot, $quote->totalAgorot)
                + ['savings_agorot' => $quote->savingsAgorot] + $stamps,
            'sub_orders' => $subOrders,
            'items' => $items,
            'discounts' => $discounts,
            'alternatives' => $alternatives,
            'snapshots' => $snapshots,
            'view' => new OrderView(
                $orderId,
                OrderStatus::Placed,
                $quote->currency,
                $customerId,
                $now,
                $quote->subtotalAgorot,
                $quote->discountAgorot,
                $quote->totalAgorot,
                $quote->savingsAgorot,
                $subViews,
            ),
        ];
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
            subOrders: array_values($order->subOrders->map(static fn(SubOrder $sub): SubOrderView => new SubOrderView(
                id: $sub->id,
                vendorId: (int) $sub->vendor_id,
                vendorName: $sub->vendor_name,
                status: $sub->status,
                subtotalAgorot: $sub->subtotal_agorot,
                discountAgorot: $sub->discount_agorot,
                totalAgorot: $sub->total_agorot,
                // Plain DateTimeImmutable: Carbon is not on the cache's serializable_classes list.
                notifiedAt: $sub->notified_at === null ? null : DateTimeImmutable::createFromInterface($sub->notified_at),
                items: array_values($sub->items->map(static fn(OrderItem $item): OrderItemView => new OrderItemView(
                    id: $item->id,
                    productId: (int) $item->product_id,
                    productName: $item->product_name,
                    quantity: $item->quantity,
                    unitPriceAgorot: $item->unit_price_agorot,
                    subtotalAgorot: $item->subtotal_agorot,
                    discounts: array_values($item->discounts->map(static fn(OrderItemDiscount $d): AppliedDiscount => new AppliedDiscount(
                        (int) $d->discount_rule_id,
                        $d->rule_key,
                        $d->label,
                        $d->basis_points,
                        $d->amount_agorot,
                    ))->all()),
                    discountAgorot: $item->discount_agorot,
                    totalAgorot: $item->total_agorot,
                    savingsAgorot: $item->savings_agorot,
                    alternatives: array_values($item->alternatives->map(static fn(OrderItemAlternative $a): OfferAlternative => new OfferAlternative(
                        vendorId: (int) $a->vendor_id,
                        vendorName: $a->vendor_name,
                        unitPriceAgorot: $a->unit_price_agorot,
                        extraCostAgorot: $a->extra_cost_agorot,
                    ))->all()),
                ))->all()),
            ))->all()),
        );
    }

    private static function itemView(string $itemId, PricedLine $line): OrderItemView
    {
        return new OrderItemView(
            $itemId,
            $line->productId,
            $line->productName,
            $line->quantity,
            $line->offer->priceAgorot,
            $line->subtotalAgorot,
            $line->discounts,
            $line->discountAgorot,
            $line->totalAgorot,
            $line->savingsAgorot,
            $line->alternatives,
        );
    }

    private static function orderKey(string $orderId): string
    {
        return "v2:order:{$orderId}"; // v2: savings + alternatives
    }

    private static function idempotencyKey(string $key): string
    {
        return "v1:idem:{$key}";
    }
}
