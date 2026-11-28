<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use PHPUnit\Framework\Attributes\DataProvider;

final class QuoteTest extends ApiTestCase
{
    public function test_the_golden_cart_quote(): void
    {
        $this->apiPost('/api/cart/quote', self::goldenCart())
            ->assertOk()
            ->assertJsonPath('currency', 'ILS')
            ->assertJsonPath('customer', ['id' => 1, 'name' => 'Dana Levi', 'loyalty_tier' => 'gold'])
            ->assertJsonPath('lines.1', [
                'product_id' => 2, 'product_name' => 'USB-C Cable', 'category_id' => 1, 'quantity' => 5,
                'vendor' => ['id' => 1, 'name' => 'TechZone'], 'vendor_product_id' => 3,
                'unit_price_agorot' => 2_990, 'subtotal_agorot' => 14_950,
                'discounts' => [
                    ['rule_key' => 'quantity_threshold', 'label' => 'Buy 5+ -5%', 'basis_points' => 500, 'amount_agorot' => 748],
                    ['rule_key' => 'loyalty', 'label' => 'Gold member -5%', 'basis_points' => 500, 'amount_agorot' => 710],
                ],
                'discount_agorot' => 1_458, 'total_agorot' => 13_492,
                'savings_agorot' => 0,
                'alternatives' => [
                    ['vendor' => ['id' => 2, 'name' => 'MegaStore'], 'unit_price_agorot' => 2_990, 'extra_cost_agorot' => 0],
                    ['vendor' => ['id' => 5, 'name' => 'CityMarket'], 'unit_price_agorot' => 3_290, 'extra_cost_agorot' => 1_500],
                    ['vendor' => ['id' => 4, 'name' => 'PrimeDeals'], 'unit_price_agorot' => 3_490, 'extra_cost_agorot' => 2_500],
                ],
            ])
            ->assertJsonPath('vendors', [
                ['vendor_id' => 2, 'vendor_name' => 'MegaStore', 'product_ids' => [1], 'subtotal_agorot' => 8_490, 'discount_agorot' => 425, 'total_agorot' => 8_065],
                ['vendor_id' => 1, 'vendor_name' => 'TechZone', 'product_ids' => [2], 'subtotal_agorot' => 14_950, 'discount_agorot' => 1_458, 'total_agorot' => 13_492],
                ['vendor_id' => 3, 'vendor_name' => 'BookNook', 'product_ids' => [3], 'subtotal_agorot' => 23_800, 'discount_agorot' => 3_451, 'total_agorot' => 20_349],
            ])
            ->assertJsonPath('totals', ['subtotal_agorot' => 47_240, 'discount_agorot' => 5_334, 'total_agorot' => 41_906, 'savings_agorot' => 2_500]);
    }

    public function test_an_unavailable_product_is_named_in_the_error(): void
    {
        $this->apiPost('/api/cart/quote', ['lines' => [['product_id' => 7, 'quantity' => 1], ['product_id' => 999, 'quantity' => 1]]])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'PRODUCT_UNAVAILABLE')
            ->assertJsonPath('error.details.product_ids', [7, 999])
            ->assertJsonStructure(['error' => ['code', 'message', 'details'], 'request_id']);
    }

    public function test_a_guest_is_priced_at_the_standard_tier_with_no_loyalty_discount(): void
    {
        $this->signOut();

        $this->apiPost('/api/cart/quote', self::goldenCart())
            ->assertOk()
            ->assertJsonPath('customer', null)
            // The golden cart without Gold's 5%: 84.90 + 142.02 (747.5 rounds half-up to 748) + 214.20
            ->assertJsonPath('totals.total_agorot', 44_112)
            ->assertJsonMissingPath('lines.0.discounts.0');
    }

    public function test_each_line_compares_the_other_vendors_and_counts_the_saving(): void
    {
        $this->apiPost('/api/cart/quote', self::goldenCart())
            ->assertOk()
            // Mouse at MegaStore 84.90: TechZone 89.90, PrimeDeals 92.90, CityMarket 99.90
            ->assertJsonPath('lines.0.alternatives', [
                ['vendor' => ['id' => 1, 'name' => 'TechZone'], 'unit_price_agorot' => 8_990, 'extra_cost_agorot' => 500],
                ['vendor' => ['id' => 4, 'name' => 'PrimeDeals'], 'unit_price_agorot' => 9_290, 'extra_cost_agorot' => 800],
                ['vendor' => ['id' => 5, 'name' => 'CityMarket'], 'unit_price_agorot' => 9_990, 'extra_cost_agorot' => 1_500],
            ])
            ->assertJsonPath('lines.0.savings_agorot', 500)
            // Cable: MegaStore ties TechZone at 29.90, so nothing was saved against it
            ->assertJsonPath('lines.1.alternatives.0.vendor.name', 'MegaStore')
            ->assertJsonPath('lines.1.savings_agorot', 0)
            // Clean Code ×2 at BookNook 119: next is PrimeDeals 129 → 2 × 10.00
            ->assertJsonPath('lines.2.savings_agorot', 2_000)
            ->assertJsonPath('totals.savings_agorot', 2_500)
            ->assertJsonPath('totals.total_agorot', 41_906);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function invalidBodies(): array
    {
        $line = ['product_id' => 1, 'quantity' => 1];

        return [
            'no lines' => [['lines' => []], 'lines'],
            'a client-sent price' => [['lines' => [$line + ['unit_price_agorot' => 1]]], 'lines.0.unit_price_agorot'],
            'an unknown top-level field' => [['lines' => [$line], 'coupon' => 'X'], 'coupon'],
            'a repeated product' => [['lines' => [$line, $line]], 'lines.0.product_id'],
            'quantity zero' => [['lines' => [['product_id' => 1, 'quantity' => 0]]], 'lines.0.quantity'],
            'quantity over 999' => [['lines' => [['product_id' => 1, 'quantity' => 1_000]]], 'lines.0.quantity'],
            'more than 100 lines' => [['lines' => array_map(static fn(int $i): array => ['product_id' => $i, 'quantity' => 1], range(1, 101))], 'lines'],
            'a client-sent customer' => [['customer_id' => 1, 'lines' => [$line]], 'customer_id'],
        ];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('invalidBodies')]
    public function test_an_invalid_body_is_rejected_with_the_field_named(array $body, string $field): void
    {
        $this->apiPost('/api/cart/quote', $body)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['fields' => [$field]]]]);
    }
}
