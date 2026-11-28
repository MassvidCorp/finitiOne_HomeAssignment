<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $product_id
 * @property string $product_name
 * @property int $quantity
 * @property int $unit_price_agorot
 * @property int $subtotal_agorot
 * @property int $discount_agorot
 * @property int $total_agorot
 * @property int $savings_agorot
 * @property-read \Illuminate\Database\Eloquent\Collection<int, OrderItemDiscount> $discounts
 * @property-read \Illuminate\Database\Eloquent\Collection<int, OrderItemAlternative> $alternatives
 */
#[Fillable(['sub_order_id', 'product_id', 'vendor_product_id', 'product_name', 'quantity', 'unit_price_agorot', 'subtotal_agorot', 'discount_agorot', 'total_agorot', 'savings_agorot'])]
final class OrderItem extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    #[\Override]
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price_agorot' => 'integer',
            'subtotal_agorot' => 'integer',
            'discount_agorot' => 'integer',
            'total_agorot' => 'integer',
            'savings_agorot' => 'integer',
        ];
    }

    /** @return BelongsTo<SubOrder, $this> */
    public function subOrder(): BelongsTo
    {
        return $this->belongsTo(SubOrder::class);
    }

    /** @return HasMany<OrderItemDiscount, $this> */
    public function discounts(): HasMany
    {
        return $this->hasMany(OrderItemDiscount::class);
    }

    /** @return HasMany<OrderItemAlternative, $this> */
    public function alternatives(): HasMany
    {
        return $this->hasMany(OrderItemAlternative::class);
    }
}
