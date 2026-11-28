<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Data\AppliedDiscount;
use App\Data\CustomerData;
use App\Data\DiscountRuleRow;
use App\Data\PricingLine;

interface DiscountRuleInterface
{
    public const string TAG = 'discount.rules';

    /** Matches discount_rules.rule_key. */
    public function key(): string;

    /** Ascending application order. */
    public function priority(): int;

    /**
     * Turn this rule's rows into lookup maps once. The result is cached in v1:discounts.
     *
     * @param list<DiscountRuleRow> $rows
     * @return array<array-key, mixed>
     */
    public function compile(array $rows): array;

    /**
     * @param array<array-key, mixed> $compiled what compile() returned
     */
    public function apply(PricingLine $line, CustomerData $customer, array $compiled): ?AppliedDiscount;
}
