<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\DiscountRuleInterface;
use App\Data\DiscountRuleRow;
use App\Enums\LoyaltyTier;
use App\Exceptions\Domain\MisconfiguredDiscountRule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Owns discount_rules and v1:discounts: loads the rows and has each rule compile its own. */
final class DiscountConfigService
{
    /** @var array<string, DiscountRuleInterface> */
    private readonly array $rules;

    /** @param iterable<DiscountRuleInterface> $rules the discount.rules tag */
    public function __construct(iterable $rules)
    {
        $byKey = [];
        foreach ($rules as $rule) {
            $byKey[$rule->key()] = $rule;
        }
        $this->rules = $byKey;
    }

    /**
     * @return array<string, array<array-key, mixed>> rule key → that rule's compiled map
     *
     * @throws MisconfiguredDiscountRule
     */
    public function compiled(): array
    {
        return Cache::remember('v1:discounts', config()->integer('marketplace.cache_ttl.discounts'), fn(): array => $this->compile($this->activeRows()));
    }

    /**
     * Every registered rule gets an entry, even with no rows, so PricingService never checks.
     * A row whose rule_key has no class fails loudly here, at load time, never silently at checkout.
     *
     * @param list<DiscountRuleRow> $rows
     * @return array<string, array<array-key, mixed>>
     */
    private function compile(array $rows): array
    {
        $byKey = array_fill_keys(array_keys($this->rules), []);
        foreach ($rows as $row) {
            if (! isset($byKey[$row->ruleKey])) {
                throw new MisconfiguredDiscountRule($row->ruleKey, $row->id, 'no discount rule class has this key');
            }
            $byKey[$row->ruleKey][] = $row;
        }

        $compiled = [];
        foreach ($this->rules as $key => $rule) {
            $compiled[$key] = $rule->compile($byKey[$key]);
        }

        return $compiled;
    }

    /** @return list<DiscountRuleRow> */
    private function activeRows(): array
    {
        return array_values(DB::table('discount_rules')
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'rule_key', 'label', 'basis_points', 'category_id', 'min_quantity', 'loyalty_tier'])
            ->map(static function (object $row): DiscountRuleRow {
                /** @var object{id: string, rule_key: string, label: string, basis_points: string, category_id: ?string, min_quantity: ?string, loyalty_tier: ?string} $row */
                return new DiscountRuleRow(
                    id: (int) $row->id,
                    ruleKey: $row->rule_key,
                    label: $row->label,
                    basisPoints: (int) $row->basis_points,
                    categoryId: $row->category_id === null ? null : (int) $row->category_id,
                    minQuantity: $row->min_quantity === null ? null : (int) $row->min_quantity,
                    loyaltyTier: $row->loyalty_tier === null ? null : LoyaltyTier::from($row->loyalty_tier),
                );
            })
            ->all());
    }
}
