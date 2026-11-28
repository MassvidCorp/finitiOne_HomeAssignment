<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LoyaltyTier;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One configured instance of a discount rule; rule_key names the class that applies it. */
#[Fillable(['rule_key', 'label', 'basis_points', 'category_id', 'min_quantity', 'loyalty_tier', 'is_active'])]
final class DiscountRule extends Model
{
    /** @return array<string, string> */
    #[\Override]
    protected function casts(): array
    {
        return [
            'basis_points' => 'integer',
            'min_quantity' => 'integer',
            'loyalty_tier' => LoyaltyTier::class,
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
