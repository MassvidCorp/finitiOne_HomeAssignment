<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $vendor_id
 * @property string $vendor_name
 * @property int $unit_price_agorot
 * @property int $extra_cost_agorot
 * @property int $sequence
 */
final class OrderItemAlternative extends Model
{
    public const null UPDATED_AT = null;

    /** @return array<string, string> */
    #[\Override]
    protected function casts(): array
    {
        return [
            'unit_price_agorot' => 'integer',
            'extra_cost_agorot' => 'integer',
            'sequence' => 'integer',
        ];
    }

    /** @return BelongsTo<OrderItem, $this> */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }
}
