<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Helpers\SearchTerms;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * The demo catalog. Products 1–3, their offers, the rules and Dana Levi are the worked example in
 * docs/architecture.md §6.4 (the golden cart: 47240 − 5334 = 41906); change them and that test
 * changes. Products 4–7 only round out the catalog and match none of the golden cart's lines.
 */
final class DemoSeeder extends Seeder
{
    public const string DEMO_PASSWORD = 'password';

    public function run(): void
    {
        $now = now();

        $this->insertWithIds('categories', [
            ['id' => 1, 'name' => 'Electronics'],
            ['id' => 2, 'name' => 'Books'],
        ], $now);

        $this->insertWithIds('vendors', [
            ['id' => 1, 'name' => 'TechZone', 'email' => 'orders@techzone.example'],
            ['id' => 2, 'name' => 'MegaStore', 'email' => 'vendors@megastore.example'],
            ['id' => 3, 'name' => 'BookNook', 'email' => 'shop@booknook.example'],
            ['id' => 4, 'name' => 'PrimeDeals', 'email' => 'orders@primedeals.example'],
            ['id' => 5, 'name' => 'CityMarket', 'email' => 'sales@citymarket.example'],
        ], $now);

        $products = [
            ['id' => 1, 'category_id' => 1, 'sku' => 'EL-MOUSE-01', 'name' => 'Wireless Mouse'],
            ['id' => 2, 'category_id' => 1, 'sku' => 'EL-CABLE-01', 'name' => 'USB-C Cable'],
            ['id' => 3, 'category_id' => 2, 'sku' => 'BK-CLEAN-01', 'name' => 'Clean Code'],
            ['id' => 4, 'category_id' => 1, 'sku' => 'EL-KEYB-01', 'name' => 'Mechanical Keyboard'],
            ['id' => 5, 'category_id' => 2, 'sku' => 'BK-PRAG-01', 'name' => 'The Pragmatic Programmer'],
            ['id' => 6, 'category_id' => 1, 'sku' => 'EL-HEAD-01', 'name' => 'Noise-Cancelling Headphones'],
            ['id' => 7, 'category_id' => 1, 'sku' => 'EL-STAND-01', 'name' => 'Laptop Stand'],
        ];
        $this->insertWithIds('products', $products, $now);
        DB::table('product_terms')->insert(array_merge(...array_map(
            static fn(array $product): array => array_map(
                static fn(string $term): array => ['term' => $term, 'product_id' => $product['id']],
                SearchTerms::from("{$product['name']} {$product['sku']}"),
            ),
            $products,
        )));

        $this->insertWithIds('vendor_products', [
            ['id' => 1, 'vendor_id' => 1, 'product_id' => 1, 'price_agorot' => 8990, 'is_active' => true],
            ['id' => 2, 'vendor_id' => 2, 'product_id' => 1, 'price_agorot' => 8490, 'is_active' => true],
            ['id' => 3, 'vendor_id' => 1, 'product_id' => 2, 'price_agorot' => 2990, 'is_active' => true],
            ['id' => 4, 'vendor_id' => 2, 'product_id' => 2, 'price_agorot' => 2990, 'is_active' => true],
            ['id' => 5, 'vendor_id' => 2, 'product_id' => 3, 'price_agorot' => 13900, 'is_active' => true],
            ['id' => 6, 'vendor_id' => 3, 'product_id' => 3, 'price_agorot' => 11900, 'is_active' => true],
            ['id' => 7, 'vendor_id' => 1, 'product_id' => 4, 'price_agorot' => 34900, 'is_active' => true],
            ['id' => 8, 'vendor_id' => 2, 'product_id' => 4, 'price_agorot' => 36900, 'is_active' => true],
            ['id' => 9, 'vendor_id' => 3, 'product_id' => 5, 'price_agorot' => 15900, 'is_active' => true],
            ['id' => 10, 'vendor_id' => 2, 'product_id' => 6, 'price_agorot' => 89900, 'is_active' => true],
            ['id' => 11, 'vendor_id' => 1, 'product_id' => 6, 'price_agorot' => 92900, 'is_active' => true],
            // The stand's only offer is withdrawn: the product exists but can't be bought or listed.
            ['id' => 12, 'vendor_id' => 1, 'product_id' => 7, 'price_agorot' => 12900, 'is_active' => false],
            // More offers to compare against. Every one costs more than the product's current
            // winner, so the winners and the golden cart (₪419.06) stay exactly as they were.
            ['id' => 13, 'vendor_id' => 4, 'product_id' => 1, 'price_agorot' => 9290, 'is_active' => true],
            ['id' => 14, 'vendor_id' => 5, 'product_id' => 1, 'price_agorot' => 9990, 'is_active' => true],
            ['id' => 15, 'vendor_id' => 4, 'product_id' => 2, 'price_agorot' => 3490, 'is_active' => true],
            ['id' => 16, 'vendor_id' => 5, 'product_id' => 2, 'price_agorot' => 3290, 'is_active' => true],
            ['id' => 17, 'vendor_id' => 4, 'product_id' => 3, 'price_agorot' => 12900, 'is_active' => true],
            ['id' => 18, 'vendor_id' => 5, 'product_id' => 3, 'price_agorot' => 14500, 'is_active' => true],
            ['id' => 19, 'vendor_id' => 4, 'product_id' => 4, 'price_agorot' => 37900, 'is_active' => true],
            ['id' => 20, 'vendor_id' => 5, 'product_id' => 4, 'price_agorot' => 35900, 'is_active' => true],
            ['id' => 21, 'vendor_id' => 4, 'product_id' => 5, 'price_agorot' => 17900, 'is_active' => true],
            ['id' => 22, 'vendor_id' => 5, 'product_id' => 5, 'price_agorot' => 16900, 'is_active' => true],
            ['id' => 23, 'vendor_id' => 4, 'product_id' => 6, 'price_agorot' => 94900, 'is_active' => true],
            ['id' => 24, 'vendor_id' => 5, 'product_id' => 6, 'price_agorot' => 99900, 'is_active' => true],
        ], $now);

        // Demo accounts, all with the password "password" (README). Hashed once: bcrypt is slow on purpose.
        $password = Hash::make(self::DEMO_PASSWORD);
        $this->insertWithIds('customers', [
            ['id' => 1, 'name' => 'Dana Levi', 'email' => 'dana@example.com', 'loyalty_tier' => 'gold', 'password' => $password],
            ['id' => 2, 'name' => 'Yossi Cohen', 'email' => 'yossi@example.com', 'loyalty_tier' => 'silver', 'password' => $password],
            ['id' => 3, 'name' => 'Noa Mizrahi', 'email' => 'noa@example.com', 'loyalty_tier' => 'none', 'password' => $password],
        ], $now);

        $rule = static fn(int $id, string $key, string $label, int $bp, ?int $category = null, ?int $minQty = null, ?string $tier = null): array => [
            'id' => $id, 'rule_key' => $key, 'label' => $label, 'basis_points' => $bp,
            'category_id' => $category, 'min_quantity' => $minQty, 'loyalty_tier' => $tier, 'is_active' => true,
        ];
        $this->insertWithIds('discount_rules', [
            $rule(1, 'quantity_threshold', 'Buy 5+ -5%', 500, minQty: 5),
            $rule(2, 'quantity_threshold', 'Buy 10+ -10%', 1000, minQty: 10),
            $rule(3, 'category', 'Books -10%', 1000, category: 2),
            $rule(4, 'loyalty', 'Gold member -5%', 500, tier: 'gold'),
            $rule(5, 'loyalty', 'Silver member -3%', 300, tier: 'silver'),
        ], $now);
    }

    /**
     * Fixed ids keep demos and tests deterministic: identity values are not rolled back between
     * tests. SQL Server accepts explicit identity values only inside IDENTITY_INSERT, which is
     * per session, so it runs on the same connection as the insert.
     *
     * @param literal-string $table a name written in this file, never input
     * @param non-empty-list<array<string, mixed>> $rows
     */
    private function insertWithIds(string $table, array $rows, \DateTimeInterface $now): void
    {
        $stamped = array_map(static fn(array $row): array => $row + ['created_at' => $now, 'updated_at' => $now], $rows);

        DB::unprepared("SET IDENTITY_INSERT [{$table}] ON");
        try {
            DB::table($table)->insert($stamped);
        } finally {
            DB::unprepared("SET IDENTITY_INSERT [{$table}] OFF");
        }
    }
}
