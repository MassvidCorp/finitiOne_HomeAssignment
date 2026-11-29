<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\Cart;
use App\Data\OrderDraft;
use App\Data\PlacedOrder;
use App\Data\SubOrderSnapshot;
use App\Enums\SubOrderStatus;
use App\Exceptions\Domain\IdempotencyKeyReused;
use App\Exceptions\Domain\PriceChanged;
use App\Exceptions\Domain\TotalsMismatch;
use App\Helpers\OrderBuilder;
use App\Jobs\NotifyVendorJob;
use DateTimeImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Places orders and records vendor notifications: the only writer of the order tables. Owns
 * v1:idem:{key}. Reading orders is OrderReadService's job (architecture §7).
 */
final class OrderService
{
    /** SQL Server binds at most 2,100 parameters per statement; a discount row binds 8, an alternative 7. */
    private const int CHILD_ROWS_PER_INSERT = 250;

    public function __construct(
        private readonly PricingService $pricing,
        private readonly OrderReadService $orders,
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
        // RequireCustomer guards the route, so a guest cart never reaches this point.
        $customerId = $cart->customerId ?? throw new LogicException('An order needs a signed-in customer.');
        $fingerprint = $cart->fingerprint();

        // A retry of a request that already succeeded: answered from Redis, no query.
        $replay = Cache::get(self::idempotencyKey($idempotencyKey));
        if (is_array($replay) && is_string($replay['order_id'] ?? null) && is_string($replay['fingerprint'] ?? null)) {
            return $this->replay($replay['order_id'], $replay['fingerprint'], $fingerprint);
        }

        // Price from SQL Server, never the cache: the charged price is the stored price.
        $quote = $this->pricing->quote($cart, authoritative: true);

        // The customer never pays an amount they didn't confirm.
        if ($quote->totalAgorot !== $expectedTotalAgorot) {
            $existing = $this->findIdByKey($idempotencyKey);
            if ($existing !== null) {
                return $this->replay($existing['id'], $existing['fingerprint'], $fingerprint);
            }
            throw new PriceChanged($quote);
        }

        $draft = OrderBuilder::build($quote, $customerId, $idempotencyKey, $fingerprint, new DateTimeImmutable(), static fn(): string => (string) Str::ulid());

        try {
            $this->save($draft);
        } catch (UniqueConstraintViolationException $e) {
            // A concurrent request with the same key committed first: the engine decided.
            if (! str_contains($e->getMessage(), 'orders_idempotency_key_unique')) {
                throw $e;
            }
            $winner = $this->findIdByKey($idempotencyKey) ?? throw $e;

            return $this->replay($winner['id'], $winner['fingerprint'], $fingerprint);
        }

        // After commit: the order and the key are readable without a query.
        $this->orders->remember($draft->view);
        Cache::put(self::idempotencyKey($idempotencyKey), ['order_id' => $draft->view->id, 'fingerprint' => $fingerprint], config()->integer('marketplace.cache_ttl.idempotency'));

        return new PlacedOrder($draft->view, created: true);
    }

    /** Guarded status transition (only from pending), then drop the cached order. One query. */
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

        $this->orders->forget($subOrder->orderId);
    }

    /** The transaction holds only the inserts, so its locks last milliseconds. */
    private function save(OrderDraft $draft): void
    {
        DB::transaction(static function () use ($draft): void {
            DB::table('orders')->insert($draft->order);
            DB::table('sub_orders')->insert($draft->subOrders);
            DB::table('order_items')->insert($draft->items);
            foreach (array_chunk($draft->discounts, self::CHILD_ROWS_PER_INSERT) as $chunk) {
                DB::table('order_item_discounts')->insert($chunk);
            }
            foreach (array_chunk($draft->alternatives, self::CHILD_ROWS_PER_INSERT) as $chunk) {
                DB::table('order_item_alternatives')->insert($chunk);
            }
            foreach ($draft->snapshots as $snapshot) {
                NotifyVendorJob::dispatch($snapshot)->afterCommit(); // a rolled-back order notifies no one
            }
        }, attempts: 3);
    }

    private function replay(string $orderId, string $storedFingerprint, string $fingerprint): PlacedOrder
    {
        if (! hash_equals($storedFingerprint, $fingerprint)) {
            throw new IdempotencyKeyReused();
        }

        return new PlacedOrder($this->orders->get($orderId), created: false);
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

    private static function idempotencyKey(string $key): string
    {
        return "v1:idem:{$key}";
    }
}
