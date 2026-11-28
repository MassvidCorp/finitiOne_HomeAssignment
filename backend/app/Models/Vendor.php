<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'email'])]
final class Vendor extends Model
{
    /** @return HasMany<VendorProduct, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(VendorProduct::class);
    }
}
