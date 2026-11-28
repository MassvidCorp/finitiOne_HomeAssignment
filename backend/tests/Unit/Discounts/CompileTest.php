<?php

declare(strict_types=1);

namespace Tests\Unit\Discounts;

use App\Contracts\DiscountRuleInterface;
use App\Data\DiscountRuleRow;
use App\Discounts\CategoryDiscountRule;
use App\Discounts\LoyaltyCustomerDiscountRule;
use App\Discounts\QuantityThresholdRule;
use App\Exceptions\Domain\MisconfiguredDiscountRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\PricingFixtures as F;

/** Bad configuration fails when the rules compile, never silently at checkout. */
final class CompileTest extends TestCase
{
    /** @return array<string, array{DiscountRuleInterface, DiscountRuleRow, string}> */
    public static function rowsMissingTheirParameter(): array
    {
        return [
            'quantity rule without min_quantity' => [new QuantityThresholdRule(), F::row(1, 'quantity_threshold', 500), 'min_quantity'],
            'category rule without category_id' => [new CategoryDiscountRule(), F::row(2, 'category', 500), 'category_id'],
            'loyalty rule without loyalty_tier' => [new LoyaltyCustomerDiscountRule(), F::row(3, 'loyalty', 500), 'loyalty_tier'],
        ];
    }

    #[DataProvider('rowsMissingTheirParameter')]
    public function test_a_row_missing_its_required_parameter_throws(DiscountRuleInterface $rule, DiscountRuleRow $row, string $parameter): void
    {
        $this->expectException(MisconfiguredDiscountRule::class);
        $this->expectExceptionMessage("row {$row->id}: {$parameter} is required");

        $rule->compile([$row]);
    }
}
