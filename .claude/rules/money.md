# Money — integer agorot, basis points, one rounding rule

Money errors are the most expensive bugs in this system: they are silent, they compound, and
they reach customers. Every rule below exists to make them impossible rather than unlikely.

## Representation

| Concept | Type | Example |
|---|---|---|
| Amount | `int` agorot (1 ₪ = 100) | `12990` = ₪129.90 |
| Percentage | `int` basis points (1% = 100 bp) | `1000` = 10% |
| DB column | `bigInteger` (SQL Server `bigint`) | `price_agorot`, `discount_agorot` |
| JSON field | integer, suffixed `_agorot` | `"unit_price_agorot": 12990` |
| Display | formatted on the client only | `Intl.NumberFormat('en-IL', {style:'currency', currency:'ILS'})` → `₪84.90` (`he-IL` adds RTL marks) |

Never use `float`, `decimal` casts to float, or SQL Server `MONEY`. Never divide without
choosing a rounding mode.

## The one rounding rule

All percentage math goes through `App\Helpers\Money`:

```php
final class Money
{
    /** Half-up percentage of a non-negative amount. 12990 @ 1000bp → 1299 */
    public static function percentOf(int $agorot, int $basisPoints): int
    {
        return intdiv($agorot * $basisPoints + 5_000, 10_000);
    }
}
```

`intdiv` truncates toward zero, so the `+ 5_000` makes it round half-up for non-negative inputs.
Amounts and basis points are never negative in this domain, and the helper asserts that.

## Discount application

- Discounts are computed **per line**, never per order. A sub-order total is the sum of its
  lines, and the order total is the sum of its sub-orders. Nothing is ever allocated back down,
  so the totals always reconcile exactly.
- Rules apply in ascending `priority()`. Each rule sees the line's **remaining** amount after the
  rules before it (sequential stacking).
- A line total is clamped at `0`. A discount never exceeds the remaining amount.
- Every applied discount is stored as an `order_item_discounts` row (`rule_key`, `label`,
  `basis_points`, `amount_agorot`). The order shows exactly why it costs what it costs.

## Invariants — asserted in tests

```
line.subtotal   = unit_price × quantity
line.total      = line.subtotal − Σ line.discounts      (≥ 0)
sub_order.total = Σ its lines' totals
order.total     = Σ sub_order totals
```

`OrderBuilder` checks the last two before anything is saved and throws `TotalsMismatch` if they fail.
That's cheap insurance against a future rule bug.

## Savings — vs the next-cheapest vendor (decision 28)

```
line.alternatives  = the other offers of the product, cheapest first (price, then vendor id), at most 3
alt.extra_cost     = (alt.unit_price − line.unit_price) × quantity          pre-discount
line.savings       = max(0, alternatives[0].extra_cost)                     0 with one vendor
quote/order.savings = Σ line.savings
```

- Pre-discount on purpose: the discount rules (tier, category, quantity) would apply at any vendor,
  so the price difference is the honest measure of what picking the vendor saved.
- Computed once, on the server, by `App\Helpers\PriceComparison`. The client only displays it.
- The UI always names the baseline: "compared with the next-cheapest vendors".

## Price snapshot

`order_items` stores `unit_price_agorot`, `vendor_product_id` and `savings_agorot` as they were at
order time, and `order_item_alternatives` stores the comparison (vendor, unit price, extra cost).
Later price changes never alter a placed order or what it says it saved.
