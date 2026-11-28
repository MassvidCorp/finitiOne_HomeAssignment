<?php

declare(strict_types=1);

namespace App\Discounts;

use App\Data\CustomerData;
use App\Data\DiscountRuleRow;
use App\Data\PricingLine;

/** The product's category has a configured discount. */
final class CategoryDiscountRule extends AbstractPercentageRule
{
    public const string KEY = 'category';

    #[\Override]
    public function key(): string
    {
        return self::KEY;
    }

    #[\Override]
    public function priority(): int
    {
        return 20;
    }

    /** @return array<int, DiscountRuleRow> category id → its best row */
    #[\Override]
    public function compile(array $rows): array
    {
        $byCategory = [];
        foreach ($rows as $row) {
            if ($row->categoryId === null) {
                throw $this->misconfigured($row, 'category_id is required');
            }
            $byCategory = self::keepBest($byCategory, $row->categoryId, $row);
        }

        return $byCategory;
    }

    #[\Override]
    protected function match(PricingLine $line, CustomerData $customer, array $compiled): ?DiscountRuleRow
    {
        return $compiled[$line->product->categoryId] ?? null;
    }
}
