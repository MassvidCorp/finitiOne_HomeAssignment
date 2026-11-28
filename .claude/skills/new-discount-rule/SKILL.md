---
name: new-discount-rule
description: Add a discount rule to the pricing engine — one class in app/Discounts, one line in the container tag, seed rows and unit tests. Use whenever a new kind of discount is requested (by customer attribute, product attribute, quantity, date...). Proves the extensibility contract: PricingService and OrderService stay untouched.
---

# New discount rule

The contract: **a new rule is one class plus one tag line.** If you find yourself editing
`PricingService`, `OrderService` or a resource, stop. The design has a gap. Raise it with the
user before writing more code.

Read first: `rules/architecture.md` → "Adding a discount rule", `rules/money.md`,
`docs/architecture.md` §6, `.claude/context/dependency-map.md` §3–4.

## 1. Pin the semantics before any code

Write these down and confirm them with the user if the request leaves any open:

| Question | Example answer |
|---|---|
| Key (`snake_case`, stable, stored in `discount_rules.rule_key`) | `first_order` |
| Label shown to the customer | `First order -7%` |
| Priority (where it stacks; existing: quantity 10, category 20, loyalty 30) | 25 |
| What it matches on | customer has no orders |
| Parameters per row, and which are required | `basis_points` only |
| Several rows match one line → which wins | the highest basis points (the house rule) |

**The input check.** A rule sees only `PricingLine`, `CustomerData` and its own compiled map.
If it needs a fact those don't carry (a customer's order count, say), the fact has to be added
to the DTO by the service that owns the data. That is a design change: say so, and get approval
first.

**The parameter check.** A new parameter means a new nullable typed column on `discount_rules`.
That is a schema change: ask first (`rules/sqlserver.md`).

## 2. The class

`backend/app/Discounts/<Name>Rule.php`, extending `AbstractPercentageRule`:

```php
<?php

declare(strict_types=1);

namespace App\Discounts;

use App\Data\CustomerData;
use App\Data\DiscountRuleRow;
use App\Data\PricingLine;
use App\Exceptions\Domain\MisconfiguredDiscountRule;

final class FirstOrderRule extends AbstractPercentageRule
{
    public const string KEY = 'first_order';

    #[\Override]
    public function key(): string
    {
        return self::KEY;
    }

    #[\Override]
    public function priority(): int
    {
        return 25;
    }

    /** @param list<DiscountRuleRow> $rows  @return array{best: ?DiscountRuleRow} */
    #[\Override]
    public function compile(array $rows): array
    {
        // validate every row's required parameters here; throw MisconfiguredDiscountRule
        // reduce to an O(1) lookup map: the matching step must not scan rows
    }

    #[\Override]
    protected function match(PricingLine $line, CustomerData $customer, array $compiled): ?DiscountRuleRow
    {
        // a map lookup, no loops over rows, no DB, no cache, no config()
    }
}
```

Rules are pure. All the money math is already in `AbstractPercentageRule::apply()`
(`Money::percentOf` on the line's remaining amount). The subclass only answers "which row
matches?".

## 3. Register it: the one line

`backend/app/Providers/PricingServiceProvider.php` → append the class to the
`tag([...], DiscountRuleInterface::TAG)` list. Order in the list doesn't matter: `priority()`
decides it.

## 4. Seed rows

Append the rule's rows to `DemoSeeder`. Use fixed ids and a plain bulk `insert()`. If the new rule
changes the §6.4 golden cart, it must not. Seed it so the golden cart doesn't match, or tell the
user the golden numbers change and why.

## 5. Tests

`backend/tests/Unit/Discounts/<Name>RuleTest.php`, with no DB:

- applies: the expected `AppliedDiscount` amount, computed by hand in the test;
- does not apply;
- each boundary (at the threshold, one below);
- several matching rows → the highest basis points wins;
- `compile()` throws `MisconfiguredDiscountRule` for each missing required parameter.

Then the stacking check in `Unit/Pricing/PricingServiceTest`: a line that also gets the
existing rules shows the new discount at its priority, applied to the remaining amount.

## 6. Prove the contract held

```bash
git diff --stat
```

The diff may touch only: the new rule class, `PricingServiceProvider`, `DemoSeeder`, tests,
and (if approved) one migration plus `DiscountRuleRow`. Nothing in `app/Services/`, `app/Http/`,
`app/Jobs/` or `frontend/`. The frontend renders `discounts[]` generically.

Run `make test` and `make lint`. Report the real output.

## 7. Docs in the same commit

- `docs/architecture.md` §6.2: add the rule's row to the rules table.
- `.claude/context/dependency-map.md` §3: add the class row (skill `sync-dependency-map`).
- `docs/decisions.md`: a line if its priority or semantics were a real choice.
