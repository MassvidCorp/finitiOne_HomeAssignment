<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One discount rule applied to one order line, snapshotted. Written once, never updated.
 *
 * @property string $discount_rule_id
 * @property string $rule_key
 * @property string $label
 * @property int $basis_points
 * @property int $amount_agorot
 * @property int $sequence
 */
#[Fillable(['order_item_id', 'discount_rule_id', 'rule_key', 'label', 'basis_points', 'amount_agorot', 'sequence'])]
final class OrderItemDiscount extends Model
{
    public const null UPDATED_AT = null;

    /** @return array<string, string> */
    #[\Override]
    protected function casts(): array
    {
        return [
            'basis_points' => 'integer',
            'amount_agorot' => 'integer',
            'sequence' => 'integer',
        ];
    }

    /** @return BelongsTo<OrderItem, $this> */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }
}
