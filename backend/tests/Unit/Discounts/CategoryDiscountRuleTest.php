<?php

declare(strict_types=1);

namespace Tests\Unit\Discounts;

use App\Discounts\CategoryDiscountRule;
use PHPUnit\Framework\TestCase;
use Tests\Support\PricingFixtures as F;

final class CategoryDiscountRuleTest extends TestCase
{
    public function test_a_line_in_a_discounted_category_gets_the_discount(): void
    {
        $rule = new CategoryDiscountRule();
        $compiled = $rule->compile([F::row(3, 'category', 1_000, categoryId: 2)]);

        $discount = $rule->apply(F::line(quantity: 2, categoryId: 2, priceAgorot: 11_900), F::customer(), $compiled);

        $this->assertNotNull($discount);
        $this->assertSame(2_380, $discount->amountAgorot);
        $this->assertSame(3, $discount->discountRuleId);
    }

    public function test_a_line_in_another_category_gets_nothing(): void
    {
        $rule = new CategoryDiscountRule();
        $compiled = $rule->compile([F::row(3, 'category', 1_000, categoryId: 2)]);

        $this->assertNull($rule->apply(F::line(categoryId: 1), F::customer(), $compiled));
    }

    public function test_two_rows_for_one_category_keep_the_better_one(): void
    {
        $rule = new CategoryDiscountRule();
        $compiled = $rule->compile([F::row(3, 'category', 1_000, categoryId: 2), F::row(9, 'category', 1_500, categoryId: 2)]);

        $this->assertSame(9, $rule->apply(F::line(categoryId: 2), F::customer(), $compiled)?->discountRuleId);
    }
}
