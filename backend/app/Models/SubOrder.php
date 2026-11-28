<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SubOrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The slice of an order one vendor fulfils.
 *
 * @property string $id
 * @property string $vendor_id
 * @property string $vendor_name
 * @property SubOrderStatus $status
 * @property int $subtotal_agorot
 * @property int $discount_agorot
 * @property int $total_agorot
 * @property \Carbon\CarbonImmutable|null $notified_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, OrderItem> $items
 */
#[Fillable(['order_id', 'vendor_id', 'vendor_name', 'status', 'subtotal_agorot', 'discount_agorot', 'total_agorot', 'notified_at'])]
final class SubOrder extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    #[\Override]
    protected function casts(): array
    {
        return [
            'status' => SubOrderStatus::class,
            'subtotal_agorot' => 'integer',
            'discount_agorot' => 'integer',
            'total_agorot' => 'integer',
            'notified_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
