<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $customer_id
 * @property OrderStatus $status
 * @property string $currency
 * @property int $subtotal_agorot
 * @property int $discount_agorot
 * @property int $total_agorot
 * @property int $savings_agorot
 * @property \Illuminate\Support\Carbon $created_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, SubOrder> $subOrders
 */
#[Fillable(['customer_id', 'idempotency_key', 'request_fingerprint', 'status', 'currency', 'subtotal_agorot', 'discount_agorot', 'total_agorot', 'savings_agorot'])]
final class Order extends Model
{
    use HasUlids;

    /** @return array<string, string> */
    #[\Override]
    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'subtotal_agorot' => 'integer',
            'discount_agorot' => 'integer',
            'total_agorot' => 'integer',
            'savings_agorot' => 'integer',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasMany<SubOrder, $this> */
    public function subOrders(): HasMany
    {
        return $this->hasMany(SubOrder::class);
    }
}
