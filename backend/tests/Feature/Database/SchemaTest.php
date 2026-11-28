<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The constraints in docs/architecture.md §3, proven on the real engine. */
final class SchemaTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_the_demo_seed_loads_the_worked_example(): void
    {
        $this->assertSame(
            ['categories' => 2, 'vendors' => 5, 'products' => 7, 'vendor_products' => 24, 'customers' => 3, 'discount_rules' => 5],
            array_map(static fn(string $t): int => DB::table($t)->count(), array_combine(
                ['categories', 'vendors', 'products', 'vendor_products', 'customers', 'discount_rules'],
                ['categories', 'vendors', 'products', 'vendor_products', 'customers', 'discount_rules'],
            )),
        );
        $this->assertSame('8490', DB::table('vendor_products')->where('id', 2)->value('price_agorot'));
    }

    public function test_deleting_an_order_cascades_down_the_whole_order_tree(): void
    {
        [$orderId, $subOrderId, $itemId] = $this->insertOrderTree();

        DB::table('orders')->where('id', $orderId)->delete();

        $this->assertSame(0, DB::table('sub_orders')->where('id', $subOrderId)->count());
        $this->assertSame(0, DB::table('order_items')->where('id', $itemId)->count());
        $this->assertSame(0, DB::table('order_item_discounts')->where('order_item_id', $itemId)->count());
        $this->assertSame(0, DB::table('order_item_alternatives')->where('order_item_id', $itemId)->count());
    }

    /** @return array<string, array{string, int}> */
    public static function catalogRowsReferencedByAnOrder(): array
    {
        return [
            'vendor' => ['vendors', 2],
            'offer' => ['vendor_products', 2],
            'product' => ['products', 1],
            'customer' => ['customers', 1],
            'discount rule' => ['discount_rules', 4],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('catalogRowsReferencedByAnOrder')]
    public function test_catalog_rows_used_by_an_order_cannot_be_deleted(string $table, int $id): void
    {
        $this->insertOrderTree();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/REFERENCE constraint/');

        DB::table($table)->where('id', $id)->delete();
    }

    /** @return array<string, array{string, array<string, mixed>, string}> */
    public static function checkViolations(): array
    {
        return [
            'offer price must be positive' => ['vendor_products', ['vendor_id' => 3, 'product_id' => 1, 'price_agorot' => 0], 'ck_vp_price_positive'],
            'basis points at most 10000' => ['discount_rules', ['rule_key' => 'category', 'label' => 'x', 'basis_points' => 10_001, 'category_id' => 1], 'ck_dr_basis_points'],
            'quantity tier needs at least 2' => ['discount_rules', ['rule_key' => 'quantity_threshold', 'label' => 'x', 'basis_points' => 100, 'min_quantity' => 1], 'ck_dr_min_quantity'],
            'loyalty tier is a known value' => ['customers', ['name' => 'x', 'email' => 'x@example.com', 'loyalty_tier' => 'platinum', 'password' => 'x'], 'ck_customers_tier'],
        ];
    }

    /** @param array<string, mixed> $row */
    #[\PHPUnit\Framework\Attributes\DataProvider('checkViolations')]
    public function test_check_constraints_reject_bad_rows(string $table, array $row, string $constraint): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches("/{$constraint}/");

        DB::table($table)->insert($row + ['created_at' => now(), 'updated_at' => now()]);
    }

    public function test_one_offer_per_vendor_and_product(): void
    {
        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);

        DB::table('vendor_products')->insert(['vendor_id' => 2, 'product_id' => 1, 'price_agorot' => 100, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array{string, string, string} order, sub-order and item ids */
    private function insertOrderTree(): array
    {
        $now = now();
        $ids = [(string) Str::ulid(), (string) Str::ulid(), (string) Str::ulid()];
        $money = ['subtotal_agorot' => 8490, 'discount_agorot' => 425, 'total_agorot' => 8065, 'created_at' => $now, 'updated_at' => $now];

        DB::table('orders')->insert(['id' => $ids[0], 'customer_id' => 1, 'idempotency_key' => 'schema-test-key-0001',
            'request_fingerprint' => str_repeat('a', 64), 'status' => 'placed', 'currency' => 'ILS', 'savings_agorot' => 500] + $money);
        DB::table('sub_orders')->insert(['id' => $ids[1], 'order_id' => $ids[0], 'vendor_id' => 2, 'vendor_name' => 'MegaStore', 'status' => 'pending'] + $money);
        DB::table('order_items')->insert(['id' => $ids[2], 'sub_order_id' => $ids[1], 'product_id' => 1, 'vendor_product_id' => 2,
            'product_name' => 'Wireless Mouse', 'quantity' => 1, 'unit_price_agorot' => 8490, 'savings_agorot' => 500] + $money);
        DB::table('order_item_discounts')->insert(['order_item_id' => $ids[2], 'discount_rule_id' => 4, 'rule_key' => 'loyalty',
            'label' => 'Gold member -5%', 'basis_points' => 500, 'amount_agorot' => 425, 'sequence' => 1, 'created_at' => $now]);
        DB::table('order_item_alternatives')->insert(['order_item_id' => $ids[2], 'vendor_id' => 1, 'vendor_name' => 'TechZone',
            'unit_price_agorot' => 8990, 'extra_cost_agorot' => 500, 'sequence' => 1, 'created_at' => $now]);

        return $ids;
    }
}
